<?php

namespace App\Services;

/**
 * Menerjemahkan kode vendor dan equip ID ONU dari OLT menjadi nama yang mudah
 * dibaca. Kode yang belum ada di daftar tampil apa adanya, jadi tambahkan
 * pemetaan baru di sini setelah nama perangkatnya dipastikan.
 */
class OnuDeviceCatalog
{
    /**
     * @var array<string, string>
     */
    public const BRANDS = [
        'ZTE' => 'ZTE',
        'ZTEG' => 'ZTE',
        'HWTC' => 'Huawei',
    ];

    /**
     * @var array<string, string>
     */
    public const MODELS = [
        'F450' => 'ZXHN F450',
        'F452' => 'ZXHN F452',
        'F460' => 'ZXHN F460',
        'F477' => 'ZXHN F477',
        'F609' => 'ZXHN F609',
    ];

    public static function brand(?string $code): string
    {
        $code = trim((string) $code);

        if ($code === '') {
            return '-';
        }

        return self::BRANDS[strtoupper($code)] ?? $code;
    }

    public static function model(?string $equipId): string
    {
        $equipId = trim((string) $equipId);

        if ($equipId === '') {
            return '-';
        }

        return self::MODELS[strtoupper($equipId)] ?? $equipId;
    }
}
