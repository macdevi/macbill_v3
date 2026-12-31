<?php

namespace App\Services;

use App\Models\BillingSetting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan integrasi pembayaran. Nilai dari menu Pengaturan didahulukan;
 * bila kosong atau belum bisa dibaca, dipakai nilai .env (config).
 */
class PaymentSettings
{
    public const GATEWAYS = [
        'tripay' => 'Tripay',
        'midtrans' => 'Midtrans',
        'manual' => 'Manual (QRIS / Transfer)',
    ];

    public const MODES = ['sandbox' => 'Sandbox (uji coba)', 'production' => 'Produksi'];

    public const FEE_GROUPS = [
        'qris' => 'QRIS',
        'va' => 'Virtual Account (semua bank)',
        'minimarket' => 'Minimarket (Alfamart / Indomaret)',
    ];

    private static function stored(string $column): string
    {
        try {
            $row = BillingSetting::query()->find(1);

            return trim((string) ($row?->getAttribute($column) ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    public static function gateway(): string
    {
        $stored = self::stored('payment_gateway');

        if (isset(self::GATEWAYS[$stored])) {
            return $stored;
        }

        $config = (string) config('payments.gateway');

        return isset(self::GATEWAYS[$config]) ? $config : 'tripay';
    }

    public static function midtransMode(): string
    {
        $stored = self::stored('midtrans_mode');

        if (isset(self::MODES[$stored])) {
            return $stored;
        }

        return config('midtrans.mode') === 'production' ? 'production' : 'sandbox';
    }

    public static function midtransServerKey(): string
    {
        $stored = self::stored('midtrans_server_key');

        return $stored !== '' ? $stored : trim((string) config('midtrans.server_key'));
    }

    public static function midtransSignatureKey(): string
    {
        $stored = self::stored('midtrans_signature_key');

        return $stored !== '' ? $stored : trim((string) config('midtrans.signature_key'));
    }

    /**
     * Data pembayaran manual (rekening dan QRIS) dari menu Pengaturan.
     *
     * @return array{bank: string, account: string, holder: string, whatsapp: string, qris_path: string, has_qris: bool}
     */
    public static function manual(): array
    {
        $path = self::stored('manual_qris_path');

        return [
            'bank' => self::stored('manual_bank_name'),
            'account' => self::stored('manual_account_number'),
            'holder' => self::stored('manual_account_holder'),
            'whatsapp' => self::stored('manual_admin_whatsapp'),
            'qris_path' => $path,
            'has_qris' => $path !== '' && Storage::disk('local')->exists($path),
        ];
    }

    /** @return array<string, array{percent: float, flat: int}> */
    public static function feeOverrides(): array
    {
        try {
            $value = BillingSetting::query()->find(1)?->getAttribute('midtrans_fees');
        } catch (\Throwable) {
            return [];
        }

        return is_array($value) ? $value : [];
    }

    private static function source(string $column, string $configKey): string
    {
        if (self::stored($column) !== '') {
            return 'Pengaturan ini';
        }

        return trim((string) config($configKey)) !== '' ? '.env' : 'belum diisi';
    }

    private static function hint(string $key): ?string
    {
        return $key === '' ? null : '••••'.substr($key, -4);
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(): array
    {
        return [
            'gateway' => self::gateway(),
            'gateway_source' => self::source('payment_gateway', 'payments.gateway'),
            'mode' => self::midtransMode(),
            'mode_source' => self::source('midtrans_mode', 'midtrans.mode'),
            'server_hint' => self::hint(self::midtransServerKey()),
            'server_source' => self::source('midtrans_server_key', 'midtrans.server_key'),
            'signature_hint' => self::hint(self::midtransSignatureKey()),
            'signature_source' => self::source('midtrans_signature_key', 'midtrans.signature_key'),
            'has_stored' => self::stored('payment_gateway') !== ''
                || self::stored('midtrans_mode') !== ''
                || self::stored('midtrans_server_key') !== ''
                || self::stored('midtrans_signature_key') !== '',
            'webhook_url' => Route::has('webhooks.midtrans') ? route('webhooks.midtrans') : null,
        ];
    }
}
