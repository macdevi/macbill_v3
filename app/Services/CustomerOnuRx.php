<?php

namespace App\Services;

use App\Models\OltOnu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Redaman ONU per pelanggan untuk tampilan daftar pelanggan. Hanya angka
 * redaman, dimuat sekali per permintaan.
 */
class CustomerOnuRx
{
    private const KEY = 'customer_onu_rx';

    /**
     * @return array{text: string, level: string, at: ?string}|null
     */
    public static function for(int $customerId): ?array
    {
        $request = request();
        $all = $request->attributes->get(self::KEY);

        if ($all === null) {
            $all = self::load();
            $request->attributes->set(self::KEY, $all);
        }

        return $all[$customerId] ?? null;
    }

    /**
     * @return array<int, array{text: string, level: string, at: ?string}>
     */
    private static function load(): array
    {
        if (! Schema::hasColumn('olt_onus', 'customer_id')) {
            return [];
        }

        $all = [];

        $onus = OltOnu::query()
            ->whereNotNull('customer_id')
            ->whereNotNull('rx_power')
            ->get(['customer_id', 'rx_power', 'synced_at']);

        foreach ($onus as $onu) {
            $syncedAt = $onu->synced_at;

            $all[(int) $onu->customer_id] = [
                'text' => number_format((float) $onu->rx_power, 2, ',', '.').' dBm',
                'level' => $onu->rxLevel(),
                'at' => $syncedAt === null ? null : Carbon::parse((string) $syncedAt)->format('d/m/Y H:i'),
            ];
        }

        return $all;
    }
}
