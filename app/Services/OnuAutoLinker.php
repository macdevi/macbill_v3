<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\NetworkRouter;
use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\Scopes\WilayahScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Menautkan ONU ke pelanggan tanpa tombol. Hanya selisih tepat (EXPECTED_DELTA),
 * tidak pernah menimpa tautan manual, dan berhenti bila data tidak lengkap.
 */
class OnuAutoLinker
{
    public const SOURCE_AUTO = 'auto';

    public const ACTOR = 'otomatis';

    public const MAX_DATA_AGE_MINUTES = 15;

    public function __construct(
        private readonly PppoeActiveReader $reader,
        private readonly OnuPppoeMatcher $matcher,
        private readonly OnuCustomerLinker $linker,
    ) {}

    /**
     * @return array{sessions: array<int, array<string, mixed>>, failed: array<int, string>, routers: int}
     */
    public function readSessions(): array
    {
        $routers = NetworkRouter::query()->orderBy('name')->get();
        $sessions = [];
        $failed = [];

        foreach ($routers as $router) {
            try {
                foreach ($this->reader->read($router) as $session) {
                    $sessions[] = $session + ['router' => $router->name];
                }
            } catch (Throwable $ignored) {
                $failed[] = $router->name;
            }
        }

        return ['sessions' => $sessions, 'failed' => $failed, 'routers' => $routers->count()];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sessions
     * @return array{linked: int, moved: int, held: int, skipped: array<string, int>, error: ?string}
     */
    public function run(Olt $olt, array $sessions, int $limit): array
    {
        $result = ['linked' => 0, 'moved' => 0, 'held' => 0, 'skipped' => [], 'error' => null];
        $syncedAt = $olt->last_synced_at;

        if ($olt->empty_suspect
            || $syncedAt === null
            || Carbon::parse($syncedAt)->lt(now()->subMinutes(self::MAX_DATA_AGE_MINUTES))) {
            $result['error'] = 'Data ONU belum segar, penautan dilewati.';

            return $result;
        }

        $onus = OltOnu::query()->where('olt_id', $olt->id)->get()->keyBy('id');

        $matched = $this->matcher->match(
            $onus->map(fn (OltOnu $onu): array => [
                'id' => $onu->id,
                'mac' => $onu->mac,
                'name' => $onu->name,
            ])->values()->all(),
            $sessions,
        );

        $rows = array_map(function (array $row): array {
            if ($row['status'] === 'cocok' && $row['delta'] !== OnuPppoeMatcher::EXPECTED_DELTA) {
                $row['status'] = 'perlu_cek';
            }

            return $row;
        }, $matched['rows']);

        $names = collect($rows)
            ->map(fn (array $row): ?string => $row['session']['name'] ?? null)
            ->filter()->unique()->values()->all();

        $byUsername = $names === []
            ? []
            : Customer::query()
                ->withoutGlobalScope(WilayahScope::class)
                ->whereIn('pppoe_username', $names)
                ->get(['id', 'pppoe_username'])
                ->groupBy('pppoe_username')
                ->map(fn ($group): array => $group->pluck('id')->map(fn ($id): int => (int) $id)->all())
                ->all();

        $all = OltOnu::query()
            ->whereNotNull('customer_id')
            ->get(['id', 'customer_id', 'link_source', 'status_code']);

        $existing = $all->isEmpty() ? [] : Customer::query()
            ->withoutGlobalScope(WilayahScope::class)
            ->whereIn('id', $all->pluck('customer_id')->all())
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $linked = $all->filter(fn (OltOnu $onu): bool => in_array((int) $onu->customer_id, $existing, true));
        $stale = $all->reject(fn (OltOnu $onu): bool => in_array((int) $onu->customer_id, $existing, true))
            ->pluck('id')->all();
        $current = $linked->mapWithKeys(fn (OltOnu $onu): array => [(int) $onu->id => (int) $onu->customer_id])->all();

        $plan = $this->linker->plan($rows, $byUsername, $current);
        $result['skipped'] = $plan['skipped'];

        $changes = [];

        foreach ($plan['links'] as $onuId => $customerId) {
            $changes[(int) $onuId] = ['customer' => (int) $customerId, 'release' => null];
        }

        foreach ($this->plannedMoves($rows, $byUsername, $current, $linked->keyBy('id'), $onus, $plan['links']) as $onuId => $move) {
            $changes[$onuId] = $move;
        }

        if (count($changes) > $limit) {
            $result['held'] = count($changes) - $limit;
            $changes = array_slice($changes, 0, $limit, true);
        }

        if ($changes === [] && $stale === []) {
            return $result;
        }

        $cleared = ['customer_id' => null, 'linked_by' => null, 'link_source' => null, 'linked_at' => null];
        $now = now();
        $linkedCount = 0;
        $movedCount = 0;

        try {
            DB::transaction(function () use ($changes, $stale, $olt, $now, $cleared, &$linkedCount, &$movedCount): void {
                if ($stale !== []) {
                    OltOnu::query()->whereIn('id', $stale)->update($cleared);
                }

                foreach ($changes as $onuId => $change) {
                    if ($change['release'] !== null) {
                        $released = OltOnu::query()
                            ->where('id', $change['release'])
                            ->where('customer_id', $change['customer'])
                            ->where('link_source', self::SOURCE_AUTO)
                            ->update($cleared);

                        if ($released !== 1) {
                            throw new RuntimeException('Tautan lama berubah saat dipindah.');
                        }
                    }

                    $updated = OltOnu::query()
                        ->where('id', $onuId)
                        ->where('olt_id', $olt->id)
                        ->whereNull('customer_id')
                        ->update([
                            'customer_id' => $change['customer'],
                            'linked_by' => self::ACTOR,
                            'link_source' => self::SOURCE_AUTO,
                            'linked_at' => $now,
                        ]);

                    if ($updated !== 1) {
                        throw new RuntimeException('ONU berubah saat ditautkan.');
                    }

                    $change['release'] === null ? $linkedCount++ : $movedCount++;

                    Log::info('ONU ditautkan otomatis', [
                        'olt_id' => $olt->id,
                        'onu_id' => $onuId,
                        'customer_id' => $change['customer'],
                        'dipindah_dari_onu' => $change['release'],
                    ]);
                }
            });
        } catch (Throwable $e) {
            Log::warning('Penautan ONU otomatis dibatalkan', ['olt_id' => $olt->id, 'error' => $e->getMessage()]);
            $result['error'] = 'Penautan dibatalkan: '.$e->getMessage();

            return $result;
        }

        $result['linked'] = $linkedCount;
        $result['moved'] = $movedCount;

        return $result;
    }

    /**
     * Pindahkan tautan otomatis dari ONU offline ke ONU online yang cocok tepat.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<int, int>>  $byUsername
     * @param  array<int, int>  $current
     * @param  Collection<int, OltOnu>  $linked
     * @param  Collection<int, OltOnu>  $onus
     * @param  array<int, int>  $planned
     * @return array<int, array{customer: int, release: int}>
     */
    private function plannedMoves(array $rows, array $byUsername, array $current, Collection $linked, Collection $onus, array $planned): array
    {
        $owner = array_flip($current);
        $taken = array_map('intval', array_values($planned));
        $moves = [];

        foreach ($rows as $row) {
            $onuId = $row['id'] ?? null;

            if ($onuId === null || $row['status'] !== 'cocok' || isset($current[$onuId]) || isset($planned[$onuId])) {
                continue;
            }

            $ids = array_values(array_unique($byUsername[$row['session']['name'] ?? ''] ?? []));

            if (count($ids) !== 1 || in_array((int) $ids[0], $taken, true)) {
                continue;
            }

            $customerId = (int) $ids[0];
            $holderId = $owner[$customerId] ?? null;
            $holder = $holderId === null ? null : $linked->get($holderId);
            $onu = $onus->get($onuId);

            if ($holder === null || $onu === null || $holder->link_source !== self::SOURCE_AUTO) {
                continue;
            }

            if ((int) $holder->status_code !== OltOnu::STATUS_OFFLINE || (int) $onu->status_code !== OltOnu::STATUS_ONLINE) {
                continue;
            }

            $moves[(int) $onuId] = ['customer' => $customerId, 'release' => (int) $holderId];
            $taken[] = $customerId;
        }

        return $moves;
    }
}
