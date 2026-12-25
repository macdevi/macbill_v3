<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\Scopes\WilayahScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Penautan ONU ke pelanggan otomatis. Aturan:
 * - hanya ONU yang online ikut dicocokkan, sehingga ONU offline tidak membuat ambigu;
 * - hanya selisih tepat (EXPECTED_DELTA) yang dipakai, selisih lain perlu dicek manual;
 * - tautan manual (link_source bukan auto) tidak pernah diubah atau dipindah otomatis;
 * - tautan hanya berubah bila bukti baru konsisten pada dua putaran berturut-turut;
 * - hilangnya bukti (ONU offline, sesi putus) tidak pernah melepas tautan;
 * - ganti ONU atau router memindahkan tautan ke ONU baru yang cocok;
 * - perubahan melebihi batas per putaran ditahan ke putaran berikutnya.
 * Hanya menulis ke database aplikasi, tidak ada perubahan ke OLT maupun MikroTik.
 */
class OnuAutoLinker
{
    public const CONFIRMATIONS = 2;

    public const MAX_CHANGES_PER_RUN = 30;

    public const SOURCE_AUTO = 'auto';

    private const PENDING_TTL_SECONDS = 240;

    private const MAX_OLT_AGE_SECONDS = 600;

    public function __construct(
        private PppoeActiveReader $reader,
        private OnuPppoeMatcher $matcher,
        private OnuCustomerLinker $linker,
    ) {}

    /**
     * Baris yang boleh direncanakan otomatis: selisih selain EXPECTED_DELTA
     * diturunkan jadi perlu_cek, dan baris yang menyentuh ONU atau pelanggan
     * dari tautan manual dikeluarkan.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<int, int>>  $byUsername
     * @param  array<int, int>  $manualOnuIds
     * @param  array<int, int>  $manualCustomerIds
     * @return array<int, array<string, mixed>>
     */
    public static function eligibleRows(array $rows, array $byUsername, array $manualOnuIds, array $manualCustomerIds): array
    {
        $eligible = [];

        foreach ($rows as $row) {
            if (($row['status'] ?? null) === 'cocok' && ($row['delta'] ?? null) !== OnuPppoeMatcher::EXPECTED_DELTA) {
                $row['status'] = 'perlu_cek';
            }

            $onuId = (int) ($row['id'] ?? 0);

            if ($onuId !== 0 && in_array($onuId, $manualOnuIds, true)) {
                continue;
            }

            $username = $row['session']['name'] ?? null;
            $ids = $username === null ? [] : array_values(array_unique($byUsername[$username] ?? []));

            if (count($ids) === 1 && in_array((int) $ids[0], $manualCustomerIds, true)) {
                continue;
            }

            $eligible[] = $row;
        }

        return $eligible;
    }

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
                ->withoutGlobalScope(WilayahScope::class)
                ->whereIn('pppoe_username', $names)
                ->get(['id', 'pppoe_username'])
                ->groupBy('pppoe_username')
                ->map(fn ($group): array => $group->pluck('id')->map(fn ($id): int => (int) $id)->all())
                ->all();

        $linkedOnus = OltOnu::query()->whereNotNull('customer_id')->get(['id', 'customer_id', 'link_source']);

        if ($linkedOnus->isNotEmpty()) {
            $existing = Customer::query()
                ->withoutGlobalScope(WilayahScope::class)
                ->whereIn('id', $linkedOnus->pluck('customer_id')->all())
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $linkedOnus = $linkedOnus->filter(
                fn (OltOnu $onu): bool => in_array((int) $onu->customer_id, $existing, true),
            );
        }

        $current = $linkedOnus
            ->mapWithKeys(fn (OltOnu $onu): array => [(int) $onu->id => (int) $onu->customer_id])
            ->all();

        $manual = $linkedOnus->filter(fn (OltOnu $onu): bool => $onu->link_source !== self::SOURCE_AUTO);
        $manualOnuIds = $manual->map(fn (OltOnu $onu): int => (int) $onu->id)->values()->all();
        $manualCustomerIds = $manual->map(fn (OltOnu $onu): int => (int) $onu->customer_id)->values()->all();

        $rows = self::eligibleRows($result['rows'], $byUsername, $manualOnuIds, $manualCustomerIds);

        $plan = $this->linker->plan($rows, $byUsername, $current, true);
        $confirmed = [];
        $pending = 0;
        $held = 0;

        foreach ($plan['links'] as $onuId => $customerId) {
            $key = 'onu-auto-link:'.$onuId;
            $seen = Cache::get($key);
            $count = is_array($seen) && (int) ($seen['customer'] ?? 0) === $customerId
                ? (int) ($seen['count'] ?? 0) + 1
                : 1;

            if ($count >= self::CONFIRMATIONS) {
                if (count($confirmed) < self::MAX_CHANGES_PER_RUN) {
                    $confirmed[$onuId] = true;
                    Cache::forget($key);

                    continue;
                }

                $held++;
                Cache::put($key, ['customer' => $customerId, 'count' => self::CONFIRMATIONS - 1], self::PENDING_TTL_SECONDS);

                continue;
            }

            Cache::put($key, ['customer' => $customerId, 'count' => $count], self::PENDING_TTL_SECONDS);
            $pending++;
        }

        $pending += $held;

        if ($confirmed === []) {
            return $this->result(true, $pending.' tautan menunggu konfirmasi putaran berikutnya.', 0, 0, $pending);
        }

        $confirmedRows = array_values(array_filter(
            $rows,
            fn (array $row): bool => isset($confirmed[(int) ($row['id'] ?? 0)]),
        ));

        $final = $this->linker->plan($confirmedRows, $byUsername, $current, true);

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
                        'link_source' => null,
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
                            'link_source' => self::SOURCE_AUTO,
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
            'ditahan' => $held,
        ]);

        return $this->result(
            true,
            count($final['links']).' ONU ditautkan, '.$moved.' tautan lama dilepas atau dipindah.'
                .($held > 0 ? ' '.$held.' ditahan ke putaran berikutnya.' : ''),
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
