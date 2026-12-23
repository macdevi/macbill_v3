<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Penautan ONU ke pelanggan otomatis. Aturan:
 * - hanya ONU yang online ikut dicocokkan, sehingga ONU offline tidak membuat ambigu;
 * - tautan hanya berubah bila bukti baru konsisten pada dua putaran berturut-turut;
 * - hilangnya bukti (ONU offline, sesi putus) tidak pernah melepas tautan;
 * - ganti ONU atau router memindahkan tautan ke ONU baru yang cocok;
 * - perubahan massal dalam satu putaran dibatalkan.
 * Hanya menulis ke database aplikasi, tidak ada perubahan ke OLT maupun MikroTik.
 */
class OnuAutoLinker
{
    public const CONFIRMATIONS = 2;

    public const MAX_CHANGES_PER_RUN = 30;

    private const PENDING_TTL_SECONDS = 240;

    private const MAX_OLT_AGE_SECONDS = 600;

    public function __construct(
        private PppoeActiveReader $reader,
        private OnuPppoeMatcher $matcher,
        private OnuCustomerLinker $linker,
    ) {}

    /**
     * @return array{sessions: array<int, array{name: string, caller_id: string, address?: string|null, router?: string|null}>, failed: array<int, string>, routers: int}
     */
    public function readSessions(): array
    {
        $routers = NetworkRouter::query()->orderBy('name')->get();
        $sessions = [];
        $failed = [];

        foreach ($routers as $router) {
            try {
                foreach ($this->reader->read($router) as $session) {
                    $sessions[] = $session + ['router' => (string) $router->name];
                }
            } catch (Throwable $ignored) {
                $failed[] = (string) $router->name;
            }
        }

        return ['sessions' => $sessions, 'failed' => $failed, 'routers' => $routers->count()];
    }

    /**
     * @param  array<int, array{name: string, caller_id: string, address?: string|null, router?: string|null}>  $sessions
     * @return array{ok: bool, message: string, linked: int, moved: int, pending: int}
     */
    public function run(Olt $olt, array $sessions): array
    {
        if ($olt->failing_since !== null || $olt->empty_suspect) {
            return $this->result(false, 'Pembacaan OLT sedang bermasalah, penautan dilewati.');
        }

        if ($olt->last_synced_at === null
            || Carbon::parse($olt->last_synced_at)->lessThan(now()->subSeconds(self::MAX_OLT_AGE_SECONDS))) {
            return $this->result(false, 'Data ONU sudah lama, penautan dilewati.');
        }

        if ($sessions === []) {
            return $this->result(false, 'Tidak ada sesi PPPoE terbaca, penautan dilewati.');
        }

        $onus = OltOnu::query()
            ->where('olt_id', $olt->id)
            ->where('status_code', OltOnu::STATUS_ONLINE)
            ->orderBy('pon_port')
            ->orderBy('onu_number')
            ->get();

        if ($onus->isEmpty()) {
            return $this->result(true, 'Tidak ada ONU online.');
        }

        $result = $this->matcher->match(
            $onus->map(fn (OltOnu $onu): array => [
                'id' => $onu->id,
                'mac' => $onu->mac,
                'name' => $onu->name,
            ])->all(),
            $sessions,
        );

        $names = collect($result['rows'])
            ->map(fn (array $row): ?string => $row['session']['name'] ?? null)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $byUsername = $names === []
            ? []
            : Customer::query()
                ->whereIn('pppoe_username', $names)
                ->get(['id', 'pppoe_username'])
                ->groupBy('pppoe_username')
                ->map(fn ($group): array => $group->pluck('id')->map(fn ($id): int => (int) $id)->all())
                ->all();

        $current = OltOnu::query()->whereNotNull('customer_id')->pluck('customer_id', 'id')->all();

        if ($current !== []) {
            $existing = Customer::query()
                ->whereIn('id', array_values($current))
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $current = array_filter(
                $current,
                fn ($customerId): bool => in_array((int) $customerId, $existing, true),
            );
        }

        $plan = $this->linker->plan($result['rows'], $byUsername, $current, true);
        $confirmed = [];
        $pending = 0;

        foreach ($plan['links'] as $onuId => $customerId) {
            $key = 'onu-auto-link:'.$onuId;
            $seen = Cache::get($key);
            $count = is_array($seen) && (int) ($seen['customer'] ?? 0) === $customerId
                ? (int) ($seen['count'] ?? 0) + 1
                : 1;

            if ($count >= self::CONFIRMATIONS) {
                $confirmed[$onuId] = true;
                Cache::forget($key);

                continue;
            }

            Cache::put($key, ['customer' => $customerId, 'count' => $count], self::PENDING_TTL_SECONDS);
            $pending++;
        }

        if ($confirmed === []) {
            return $this->result(true, $pending.' tautan menunggu konfirmasi putaran berikutnya.', 0, 0, $pending);
        }

        $rows = array_values(array_filter(
            $result['rows'],
            fn (array $row): bool => isset($confirmed[(int) ($row['id'] ?? 0)]),
        ));

        $final = $this->linker->plan($rows, $byUsername, $current, true);
        $changes = count($final['links']) + count($final['releases']);

        if ($changes > self::MAX_CHANGES_PER_RUN) {
            Log::warning('Penautan ONU otomatis dibatalkan: perubahan terlalu banyak.', [
                'olt' => $olt->id,
                'perubahan' => $changes,
            ]);

            return $this->result(false, 'Terlalu banyak perubahan sekaligus ('.$changes.'), dibatalkan. Periksa pembacaan OLT dan router.');
        }

        if ($final['links'] === []) {
            return $this->result(true, 'Tidak ada tautan yang perlu diubah.', 0, 0, $pending);
        }

        $now = now();

        try {
            DB::transaction(function () use ($final, $olt, $now): void {
                if ($final['releases'] !== []) {
                    OltOnu::query()->whereIn('id', $final['releases'])->update([
                        'customer_id' => null,
                        'linked_by' => null,
                        'linked_at' => null,
                    ]);
                }

                foreach ($final['links'] as $onuId => $customerId) {
                    OltOnu::query()
                        ->where('id', $onuId)
                        ->where('olt_id', $olt->id)
                        ->update([
                            'customer_id' => $customerId,
                            'linked_by' => 'otomatis',
                            'linked_at' => $now,
                        ]);
                }
            });
        } catch (QueryException $e) {
            Log::warning('Penautan ONU otomatis gagal disimpan.', ['olt' => $olt->id, 'error' => $e->getMessage()]);

            return $this->result(false, 'Penautan gagal disimpan, tidak ada yang berubah.');
        }

        $moved = count($final['releases']);

        Log::info('Penautan ONU otomatis', [
            'olt' => $olt->id,
            'links' => $final['links'],
            'dilepas' => $final['releases'],
        ]);

        return $this->result(
            true,
            count($final['links']).' ONU ditautkan, '.$moved.' tautan lama dilepas atau dipindah.',
            count($final['links']),
            $moved,
            $pending,
        );
    }

    /**
     * @return array{ok: bool, message: string, linked: int, moved: int, pending: int}
     */
    private function result(bool $ok, string $message, int $linked = 0, int $moved = 0, int $pending = 0): array
    {
        return ['ok' => $ok, 'message' => $message, 'linked' => $linked, 'moved' => $moved, 'pending' => $pending];
    }
}
