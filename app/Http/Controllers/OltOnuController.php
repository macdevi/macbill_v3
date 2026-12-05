<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltOnu;
use App\Services\HsgqOnuReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class OltOnuController extends Controller
{
    private const LIMIT = 500;

    public function index(Request $request, Olt $olt): View
    {
        $base = OltOnu::query()->where('olt_id', $olt->id);

        $summary = [
            'total' => (clone $base)->count(),
            'online' => (clone $base)->where('status_code', OltOnu::STATUS_ONLINE)->count(),
            'offline' => (clone $base)->where('status_code', OltOnu::STATUS_OFFLINE)->count(),
        ];

        $ponPorts = (clone $base)->select('pon_port')->distinct()
            ->orderBy('pon_port')->pluck('pon_port');

        $query = (clone $base)->orderBy('pon_port')->orderBy('onu_number');

        $pon = $request->integer('pon');
        if ($pon > 0) {
            $query->where('pon_port', $pon);
        }

        $status = (string) $request->query('status', '');
        if ($status === 'online') {
            $query->where('status_code', OltOnu::STATUS_ONLINE);
        } elseif ($status === 'offline') {
            $query->where('status_code', OltOnu::STATUS_OFFLINE);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function ($where) use ($search): void {
                $where->where('name', 'like', '%'.$search.'%')
                    ->orWhere('mac', 'like', '%'.$search.'%');
            });
        }

        return view('olts.onus', [
            'olt' => $olt,
            'onus' => $query->limit(self::LIMIT)->get(),
            'summary' => $summary,
            'ponPorts' => $ponPorts,
            'filters' => ['pon' => $pon, 'status' => $status, 'q' => $search],
            'lastSync' => (clone $base)->max('synced_at'),
            'limit' => self::LIMIT,
        ]);
    }

    public function sync(Olt $olt, HsgqOnuReader $reader): RedirectResponse
    {
        $back = redirect()->route('olts.onus', $olt);

        if ($olt->vendor !== 'hsgq') {
            return $back->with('onu_error', 'Pembacaan ONU baru tersedia untuk OLT HSGQ.');
        }

        try {
            $rows = $reader->read($olt);
        } catch (Throwable $ignored) {
            return $back->with('onu_error', 'ONU belum dapat dibaca lewat SNMP. Periksa IP, port UDP, community, dan izin SNMP pada perangkat.');
        }

        if ($rows === []) {
            return $back->with('onu_error', 'Tidak ada ONU yang terbaca. Data sebelumnya tidak diubah.');
        }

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

        return $back->with('status', 'Sinkronisasi selesai: '.count($rows).' ONU terbaca.');
    }
}
