<?php

namespace App\Services\Midtrans;

use App\Services\PaymentSettings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class MidtransClient
{
    public function configured(): bool
    {
        return $this->serverKey() !== '';
    }

    public function baseUrl(): string
    {
        return PaymentSettings::midtransMode() === 'production'
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Notifikasi: SHA512(order_id + status_code + gross_amount + signature key).
     *
     * @param  array<string, mixed>  $n
     */
    public function verifyNotification(array $n): bool
    {
        $key = $this->signatureKey();

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key'] as $field) {
            if (! isset($n[$field]) || ! is_scalar($n[$field]) || (string) $n[$field] === '') {
                return false;
            }
        }

        if ($key === '') {
            return false;
        }

        $expected = hash(
            'sha512',
            $n['order_id'].$n['status_code'].$n['gross_amount'].$key
        );

        return hash_equals($expected, strtolower((string) $n['signature_key']));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function charge(array $payload): array
    {
        $this->ensureConfigured();

        $request = $this->request();
        $override = config('midtrans.notification_url');

        if (is_string($override) && $override !== '') {
            $request = $request->withHeaders(['X-Override-Notification' => $override]);
        }

        $json = $request->post('/v2/charge', $payload)->json();

        if (! is_array($json) || ! in_array((string) ($json['status_code'] ?? ''), ['200', '201'], true)) {
            throw new MidtransException(
                'Midtrans charge gagal: '.self::errorDetail($json)
            );
        }

        return $json;
    }

    /**
     * Batalkan transaksi pending (QRIS, VA, minimarket). Status 200 = berhasil.
     *
     * @return array<string, mixed>
     */
    public function cancel(string $orderId): array
    {
        $this->ensureConfigured();

        $json = $this->request()->post('/v2/'.rawurlencode($orderId).'/cancel')->json();

        if (! is_array($json) || (string) ($json['status_code'] ?? '') !== '200') {
            throw new MidtransException(
                'Midtrans cancel gagal: '.self::errorDetail($json)
            );
        }

        return $json;
    }

    /**
     * Kadaluarsakan transaksi pending agar tidak bisa dibayar lagi. Status 200 = berhasil.
     *
     * @return array<string, mixed>
     */
    public function expire(string $orderId): array
    {
        $this->ensureConfigured();

        $json = $this->request()->post('/v2/'.rawurlencode($orderId).'/expire')->json();

        if (! is_array($json) || (string) ($json['status_code'] ?? '') !== '200') {
            throw new MidtransException(
                'Midtrans expire gagal: '.self::errorDetail($json)
            );
        }

        return $json;
    }

    /**
     * Status transaksi. Kode 407 (expire) dan 202 (deny) tetap berisi status yang sah.
     *
     * @return array<string, mixed>
     */
    public function status(string $orderId): array
    {
        $this->ensureConfigured();

        $json = $this->request()->get('/v2/'.rawurlencode($orderId).'/status')->json();

        if (! is_array($json) || ! isset($json['transaction_status'])) {
            throw new MidtransException(
                'Midtrans status gagal: '.self::errorDetail($json)
            );
        }

        return $json;
    }

    /**
     * Ringkas alasan gagal dari balasan Midtrans (status_message + detail validasi).
     *
     * @param  mixed  $json
     */
    private static function errorDetail($json): string
    {
        if (! is_array($json)) {
            return 'respons kosong atau bukan JSON';
        }

        $parts = [];
        $msg = trim((string) ($json['status_message'] ?? ''));

        if ($msg !== '') {
            $parts[] = $msg;
        }

        foreach (['validation_messages', 'error_messages'] as $k) {
            if (isset($json[$k]) && is_array($json[$k])) {
                foreach ($json[$k] as $m) {
                    if (is_string($m) && $m !== '') {
                        $parts[] = $m;
                    }
                }
            }
        }

        $parts[] = '(kode '.(string) ($json['status_code'] ?? '-').')';

        return mb_substr(implode('; ', $parts), 0, 300);
    }

    /**
     * Uji kunci tanpa membuat transaksi: order acak yang pasti tidak ada.
     * Kunci salah dijawab 401, kunci benar dijawab 404.
     *
     * @return array{ok: bool, message: string}
     */
    public function checkCredentials(): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'message' => 'Server Key belum diisi.'];
        }

        try {
            $json = $this->request()
                ->get('/v2/MB-CEK-'.bin2hex(random_bytes(6)).'/status')
                ->json();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Tidak dapat menghubungi Midtrans: '.mb_substr($e->getMessage(), 0, 120)];
        }

        $code = is_array($json) ? (string) ($json['status_code'] ?? '') : '';

        return match ($code) {
            '404' => ['ok' => true, 'message' => 'Server Key diterima Midtrans (mode '.PaymentSettings::midtransMode().').'],
            '401' => ['ok' => false, 'message' => 'Server Key ditolak Midtrans. Periksa kunci dan mode.'],
            default => ['ok' => false, 'message' => 'Respons tak terduga dari Midtrans (kode '.($code !== '' ? $code : '-').').'],
        };
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->withBasicAuth($this->serverKey(), '')
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    private function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw new MidtransException('Server Key Midtrans belum diisi di Pengaturan > Integrasi pembayaran.');
        }
    }

    private function serverKey(): string
    {
        return PaymentSettings::midtransServerKey();
    }

    private function signatureKey(): string
    {
        $key = PaymentSettings::midtransSignatureKey();

        return $key !== '' ? $key : $this->serverKey();
    }
}
