<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltOnu;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Satu-satunya jalur sinkronisasi ONU, dipakai halaman OLT dan penjadwal.
 * Mencatat status pembacaan di tabel olts dan tidak pernah menghapus data
 * lama ketika pembacaan gagal atau mengembalikan nol ONU.
 */
class OltOnuSynchronizer
{
    public const MIN_INTERVAL_SECONDS = 30;

    private const LOCK_SECONDS = 300;

    private const READERS = [
        'hsgq' => HsgqOnuReader::class,
        'cdata' => CdataOnuReader::class,
        'jolink' => JolinkOnuReader::class,
    ];

    /**
     * @return array{ok: bool, skipped: bool, message: string, http: int, count?: int}
     */
    public function sync(Olt $olt, bool $force = false): array
    {
        $readerClass = self::READERS[$olt->vendor] ?? null;

        if ($readerClass === null) {
            return $this->result(false, 'Pembacaan ONU baru tersedia untuk OLT HSGQ, C-Data, dan Jo-Link.', 422);
        }

        $lastAttempt = $olt->last_attempt_at;

        if (! $force
            && $lastAttempt !== null
            && Carbon::parse($lastAttempt)->greaterThan(now()->subSeconds(self::MIN_INTERVAL_SECONDS))) {
            return $this->skipped('Data masih baru, OLT tidak dibaca ulang.');
        }

        $lock = Cache::lock('olt-onu-sync:'.$olt->id, self::LOCK_SECONDS);

        if (! $lock->get()) {
            return $this->skipped('Sinkronisasi sedang berjalan.');
        }

        try {
            return $this->run($olt, app($readerClass));
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  HsgqOnuReader|CdataOnuReader|JolinkOnuReader  $reader
     * @return array{ok: bool, skipped: bool, message: string, http: int, count?: int}
     */
    private function run(Olt $olt, object $reader): array
    {
        $now = now();

        try {
            $rows = $reader->read($olt);
        } catch (Throwable $ignored) {
            $message = 'ONU belum dapat dibaca lewat SNMP. Periksa IP, port UDP, community, dan izin SNMP. Data sebelumnya tetap ditampilkan.';

            $olt->forceFill([
                'last_attempt_at' => $now,
                'failing_since' => $olt->failing_since ?? $now,
                'last_sync_error' => $message,
            ])->save();

            return $this->result(false, $message, 502);
        }

        $existing = OltOnu::query()->where('olt_id', $olt->id)->count();

        if ($rows === []) {
            if ($existing > 0) {
                $message = 'OLT mengembalikan 0 ONU padahal sebelumnya ada '.$existing.'. Data lama tidak dihapus otomatis.';

                $olt->forceFill([
                    'last_attempt_at' => $now,
                    'failing_since' => null,
                    'empty_suspect' => true,
                    'last_sync_error' => $message,
                ])->save();

                return $this->result(false, $message, 502);
            }

            $message = 'Tidak ada ONU yang terbaca. Data sebelumnya tidak diubah.';

            $olt->forceFill([
                'last_attempt_at' => $now,
                'failing_since' => null,
                'last_sync_error' => $message,
            ])->save();

            return $this->result(false, $message, 502);
        }

        $unlinked = $this->persist($olt, $rows, $now);

        $olt->forceFill([
            'last_attempt_at' => $now,
            'last_synced_at' => $now,
            'last_sync_count' => count($rows),
            'last_sync_error' => null,
            'failing_since' => null,
            'needs_resync' => false,
            'empty_suspect' => false,
        ])->save();

        $message = count($rows).' ONU terbaca pukul '
            .$now->copy()->timezone('Asia/Jakarta')->format('H:i:s').' WIB.';

        if ($unlinked > 0) {
            $message .= ' '.$unlinked.' tautan pelanggan dilepas karena perangkat ONU berubah.';
        }

        return $this->result(true, $message, 200, ['count' => count($rows)]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return int jumlah tautan pelanggan yang dilepas karena MAC berubah
     */
    private function persist(Olt $olt, array $rows, CarbonInterface $now): int
    {
        $unlinked = 0;

        DB::transaction(function () use ($olt, $rows, $now, &$unlinked): void {
            $newMacs = [];
            foreach ($rows as $row) {
                $newMacs[(int) $row['snmp_index']] = $row['mac'] ?? null;
            }

            $changed = OltOnu::query()
                ->where('olt_id', $olt->id)
                ->whereNotNull('customer_id')
                ->get(['id', 'snmp_index', 'mac'])
                ->filter(function (OltOnu $onu) use ($newMacs): bool {
                    $new = $newMacs[(int) $onu->snmp_index] ?? null;

                    return $new !== null
                        && $onu->mac !== null
                        && strtolower((string) $new) !== strtolower((string) $onu->mac);
                })
                ->pluck('id')
                ->all();

            if ($changed !== []) {
                $unlinked = OltOnu::query()->whereIn('id', $changed)->update([
                    'customer_id' => null,
                    'linked_by' => null,
                    'linked_at' => null,
                ]);
            }

            foreach (array_chunk($rows, 100) as $chunk) {
                $payload = array_map(
                    fn (array $row): array => $row + [
                        'distance_m' => null,
                        'olt_id' => $olt->id,
                        'synced_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $chunk,
                );

                OltOnu::query()->upsert(
                    $payload,
                    ['olt_id', 'snmp_index'],
                    ['pon_port', 'onu_number', 'name', 'mac', 'vendor', 'model', 'status_code', 'rx_power', 'distance_m', 'synced_at', 'updated_at'],
                );
            }

            OltOnu::query()->where('olt_id', $olt->id)
                ->where(function ($where) use ($now): void {
                    $where->whereNull('synced_at')->orWhere('synced_at', '<', $now);
                })
                ->delete();
        });

        return $unlinked;
    }

    /**
     * @return array{ok: bool, skipped: bool, message: string, http: int}
     */
    private function skipped(string $message): array
    {
        return ['ok' => true, 'skipped' => true, 'message' => $message, 'http' => 200];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{ok: bool, skipped: bool, message: string, http: int, count?: int}
     */
    private function result(bool $ok, string $message, int $http, array $extra = []): array
    {
        return ['ok' => $ok, 'skipped' => false, 'message' => $message, 'http' => $http] + $extra;
    }
}
