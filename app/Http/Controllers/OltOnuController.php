<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\CdataOnuReader;
use App\Services\HsgqOnuReader;
use App\Services\OltOnuListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class OltOnuController extends Controller
{
    private const MIN_INTERVAL_SECONDS = 30;

    private const READERS = [
        'hsgq' => HsgqOnuReader::class,
        'cdata' => CdataOnuReader::class,
    ];

    public function index(Olt $olt): RedirectResponse
    {
        return redirect()->route('olts.index', ['olt' => $olt->id]);
    }

    public function table(Request $request, Olt $olt, OltOnuListing $listing): View
    {
        return view('olts._onu-live', $listing->for($olt, $request));
    }

    public function sync(Request $request, Olt $olt): JsonResponse
    {
        $readerClass = self::READERS[$olt->vendor] ?? null;

        if ($readerClass === null) {
            return response()->json([
                'ok' => false,
                'message' => 'Pembacaan ONU baru tersedia untuk OLT HSGQ dan C-Data.',
            ], 422);
        }

        $reader = app($readerClass);

        if (! $request->boolean('force')) {
            $last = $this->lastSync($olt);

            if ($last !== null && $last->greaterThan(now()->subSeconds(self::MIN_INTERVAL_SECONDS))) {
                return response()->json([
                    'ok' => true,
                    'skipped' => true,
                    'message' => 'Data masih baru, OLT tidak dibaca ulang.',
                ]);
            }
        }

        $lock = Cache::lock('olt-onu-sync:'.$olt->id, 120);

        if (! $lock->get()) {
            return response()->json([
                'ok' => true,
                'skipped' => true,
                'message' => 'Sinkronisasi sedang berjalan.',
            ]);
        }

        try {
            try {
                $rows = $reader->read($olt);
            } catch (Throwable $ignored) {
                return response()->json([
                    'ok' => false,
                    'message' => 'ONU belum dapat dibaca lewat SNMP. Periksa IP, port UDP, community, dan izin SNMP. Data sebelumnya tetap ditampilkan.',
                ], 502);
            }

            if ($rows === []) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Tidak ada ONU yang terbaca. Data sebelumnya tidak diubah.',
                ], 502);
            }

            $this->persist($olt, $rows);
        } finally {
            $lock->release();
        }

        return response()->json([
            'ok' => true,
            'skipped' => false,
            'count' => count($rows),
            'message' => count($rows).' ONU terbaca pukul '.now()->format('H:i:s').'.',
        ]);
    }

    private function lastSync(Olt $olt): ?Carbon
    {
        $last = OltOnu::query()->where('olt_id', $olt->id)->max('synced_at');

        return $last === null ? null : Carbon::parse($last);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function persist(Olt $olt, array $rows): void
    {
        $now = now();

        DB::transaction(function () use ($olt, $rows, $now): void {
            foreach (array_chunk($rows, 100) as $chunk) {
                $payload = array_map(
                    fn (array $row): array => $row + [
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
                    ['pon_port', 'onu_number', 'name', 'mac', 'vendor', 'model', 'status_code', 'rx_power', 'synced_at', 'updated_at'],
                );
            }

            OltOnu::query()->where('olt_id', $olt->id)
                ->where(function ($where) use ($now): void {
                    $where->whereNull('synced_at')->orWhere('synced_at', '<', $now);
                })
                ->delete();
        });
    }
}
