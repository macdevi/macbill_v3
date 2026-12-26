<?php

namespace App\Services\Tripay;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TripayClient
{
    public function configured(): bool
    {
        return $this->merchantCode() !== ''
            && $this->apiKey() !== ''
            && $this->privateKey() !== '';
    }

    public function baseUrl(): string
    {
        return config('tripay.mode') === 'production'
            ? 'https://tripay.co.id/api/'
            : 'https://tripay.co.id/api-sandbox/';
    }

    /**
     * Signature transaksi closed payment:
     * HMAC-SHA256(kode merchant + merchant_ref + amount, private key).
     */
    public function signature(string $merchantRef, int $amount): string
    {
        return hash_hmac(
            'sha256',
            $this->merchantCode().$merchantRef.$amount,
            $this->privateKey()
        );
    }

    /**
     * Callback ditandatangani HMAC-SHA256 atas body mentah dengan private key,
     * dikirim di header X-Callback-Signature.
     */
    public function verifyCallback(string $rawBody, ?string $signature): bool
    {
        if ($this->privateKey() === '' || blank($signature)) {
            return false;
        }

        return hash_equals(
            hash_hmac('sha256', $rawBody, $this->privateKey()),
            (string) $signature
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createTransaction(array $payload): array
    {
        $this->ensureConfigured();

        $payload['signature'] = $this->signature(
            (string) $payload['merchant_ref'],
            (int) $payload['amount']
        );

        return $this->data(
            $this->request()->asForm()->post('transaction/create', $payload),
            'transaction/create'
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $reference): array
    {
        $this->ensureConfigured();

        return $this->data(
            $this->request()->get('transaction/detail', ['reference' => $reference]),
            'transaction/detail'
        );
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->withToken($this->apiKey())
            ->acceptJson()
            ->timeout(15);
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Response $response, string $action): array
    {
        $json = $response->json();

        if (
            ! $response->successful()
            || ! is_array($json)
            || ($json['success'] ?? false) !== true
            || ! is_array($json['data'] ?? null)
        ) {
            $message = is_array($json) ? (string) ($json['message'] ?? '') : '';

            throw new TripayException(
                'Tripay '.$action.' gagal (HTTP '.$response->status().'): '.$message
            );
        }

        return $json['data'];
    }

    private function ensureConfigured(): void
    {
        if (! $this->configured()) {
            throw new TripayException('Kunci Tripay belum diisi di .env.');
        }
    }

    private function merchantCode(): string
    {
        return (string) config('tripay.merchant_code');
    }

    private function apiKey(): string
    {
        return (string) config('tripay.api_key');
    }

    private function privateKey(): string
    {
        return (string) config('tripay.private_key');
    }
}
