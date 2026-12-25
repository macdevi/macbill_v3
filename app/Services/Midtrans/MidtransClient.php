<?php

namespace App\Services\Midtrans;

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
        return config('midtrans.mode') === 'production'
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
            throw new MidtransException('Server Key Midtrans belum diisi di .env.');
        }
    }

    private function serverKey(): string
    {
        return (string) config('midtrans.server_key');
    }

    private function signatureKey(): string
    {
        $key = (string) config('midtrans.signature_key');

        return $key !== '' ? $key : $this->serverKey();
    }
}
