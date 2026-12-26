<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\TripayPayment;
use App\Services\Tripay\TripayClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TripayPayments
{
    public function __construct(
        private TripayClient $client,
        private BillingLedger $ledger
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function channels(): array
    {
        $channels = config('tripay.channels');

        return is_array($channels) ? $channels : [];
    }

    /**
     * @param  array<int, int|string>  $priorityIds
     */
    public function create(
        Customer $customer,
        string $kind,
        int $amount,
        string $channelCode,
        array $priorityIds = []
    ): TripayPayment {
        if (! in_array($kind, ['payment', 'deposit'], true)) {
            $this->fail('Jenis pembayaran tidak valid.');
        }

        $channel = $this->channel($channelCode);
        $min = (int) $channel['min'];
        $max = (int) $channel['max'];

        if ($amount < $min || $amount > $max) {
            $this->fail(
                'Nominal '.$channel['label'].' harus antara Rp'
                .number_format($min, 0, ',', '.').' dan Rp'
                .number_format($max, 0, ',', '.').'.'
            );
        }

        $priority = array_values(array_unique(array_map('intval', $priorityIds)));

        if ($kind === 'deposit' && $priority) {
            $this->fail('Titip saldo tidak memakai pilihan invoice.');
        }

        $payment = DB::transaction(function () use (
            $customer, $kind, $amount, $channelCode, $channel, $priority
        ) {
            $locked = Customer::whereKey($customer->id)->lockForUpdate()->first();

            if (! $locked || $locked->service_status !== 'active') {
                $this->fail('Layanan pelanggan tidak aktif. Pembayaran tidak dapat dibuat.');
            }

            TripayPayment::where('open_customer_id', $locked->id)
                ->where('expired_at', '<', now())
                ->update([
                    'status' => TripayPayment::EXPIRED,
                    'open_customer_id' => null,
                ]);

            if (TripayPayment::where('open_customer_id', $locked->id)->exists()) {
                $this->fail(
                    'Masih ada pembayaran yang menunggu. Selesaikan atau tunggu sampai kedaluwarsa.'
                );
            }

            if ($kind === 'payment') {
                $open = Invoice::where('customer_id', $locked->id)
                    ->whereIn('status', ['unpaid', 'partial'])
                    ->get(['id', 'total', 'paid_amount']);

                $outstanding = (int) $open->sum(
                    fn (Invoice $invoice) => (int) $invoice->total - (int) $invoice->paid_amount
                );

                if ($outstanding <= 0) {
                    $this->fail('Tidak ada tagihan terbuka. Gunakan Titip Saldo.');
                }

                $openIds = array_map('intval', $open->modelKeys());

                if (array_diff($priority, $openIds)) {
                    $this->fail('Pilihan invoice sudah berubah. Muat ulang halaman.');
                }
            }

            return TripayPayment::create([
                'request_uuid' => (string) Str::uuid(),
                'customer_id' => $locked->id,
                'open_customer_id' => $locked->id,
                'kind' => $kind,
                'amount' => $amount,
                'fee_customer' => 0,
                'total_amount' => $amount,
                'method_code' => $channelCode,
                'gateway' => $this->gateway(),
                'merchant_ref' => 'MB-'.Str::upper(Str::random(14)),
                'status' => TripayPayment::PENDING,
                'expired_at' => CarbonImmutable::now()
                    ->addMinutes((int) $channel['expire_minutes']),
                'priority_ids' => $priority ?: null,
            ]);
        });

        try {
            $data = $this->remoteCreate($customer, $payment);

            if (blank($data['reference'] ?? null)) {
                throw new \RuntimeException('Respons Tripay tanpa reference.');
            }
        } catch (\Throwable $e) {
            report($e);

            $payment->update([
                'status' => TripayPayment::FAILED,
                'open_customer_id' => null,
            ]);

            $this->fail('Pembayaran belum dapat dibuat. Coba lagi beberapa saat.');
        }

        $fee = (int) ($data['fee_customer'] ?? 0);

        $payment->update([
            'tripay_reference' => (string) $data['reference'],
            'fee_customer' => $fee,
            'total_amount' => $amount + $fee,
            'pay_code' => isset($data['pay_code']) ? (string) $data['pay_code'] : null,
            'qr_url' => isset($data['qr_url']) ? (string) $data['qr_url'] : null,
            'checkout_url' => isset($data['checkout_url']) ? (string) $data['checkout_url'] : null,
            'raw_create' => $data,
        ]);

        return $payment->refresh();
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleCallback(string $rawBody, ?string $signature): array
    {
        if (! $this->client->verifyCallback($rawBody, $signature)) {
            return ['status' => 401, 'body' => ['success' => false, 'message' => 'Invalid signature']];
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data)) {
            return ['status' => 400, 'body' => ['success' => false, 'message' => 'Invalid payload']];
        }

        if ((int) ($data['is_closed_payment'] ?? 1) !== 1) {
            return ['status' => 200, 'body' => ['success' => true]];
        }

        $payment = TripayPayment::where(
            'merchant_ref', (string) ($data['merchant_ref'] ?? '')
        )->first();

        if (! $payment) {
            Log::warning('Callback Tripay untuk merchant_ref tidak dikenal.', [
                'merchant_ref' => $data['merchant_ref'] ?? null,
            ]);

            return ['status' => 404, 'body' => ['success' => false, 'message' => 'Unknown merchant_ref']];
        }

        try {
            $ok = $this->apply((int) $payment->id, $data);
        } catch (\Throwable $e) {
            report($e);

            return ['status' => 500, 'body' => ['success' => false, 'message' => 'Processing error']];
        }

        return $ok
            ? ['status' => 200, 'body' => ['success' => true]]
            : ['status' => 422, 'body' => ['success' => false, 'message' => 'Mismatch']];
    }

    /**
     * Memproses status dari callback atau cek status. Idempoten.
     *
     * @param  array<string, mixed>  $d
     */
    public function apply(int $paymentId, array $d): bool
    {
        return DB::transaction(function () use ($paymentId, $d): bool {
            $customerId = (int) TripayPayment::whereKey($paymentId)->value('customer_id');

            Customer::withTrashed()->whereKey($customerId)->lockForUpdate()->firstOrFail();

            $row = TripayPayment::whereKey($paymentId)->lockForUpdate()->firstOrFail();
            $status = strtoupper((string) ($d['status'] ?? ''));

            if ($row->status === TripayPayment::PAID) {
                if ($status === 'REFUND') {
                    Log::warning('Tripay REFUND untuk pembayaran yang sudah dikredit. Tinjau manual.', [
                        'tripay_payment_id' => $row->id,
                    ]);

                    $row->update([
                        'status' => TripayPayment::REFUND_FLAGGED,
                        'raw_callback' => $d,
                    ]);
                }

                return true;
            }

            if ($row->status === TripayPayment::REFUND_FLAGGED) {
                return true;
            }

            return match ($status) {
                'PAID' => $this->settle($row, $d),
                'EXPIRED' => $this->close($row, TripayPayment::EXPIRED, $d),
                'FAILED', 'REFUND' => $this->close($row, TripayPayment::FAILED, $d),
                default => true,
            };
        });
    }

    /**
     * Cek status satu pembayaran ke gateway saat pelanggan membuka halamannya.
     * Dibatasi sekali tiap 8 detik per pembayaran agar API gateway tidak dibanjiri.
     */
    public function refresh(TripayPayment $row): TripayPayment
    {
        if (
            $row->status !== TripayPayment::PENDING
            || blank($row->tripay_reference)
            || (string) $row->gateway !== $this->gateway()
            || ! Cache::add('payment-refresh:'.$row->id, 1, 8)
        ) {
            return $row;
        }

        try {
            $d = $this->remoteDetail($row);

            if (
                strtoupper((string) ($d['status'] ?? '')) === 'UNPAID'
                && $row->expired_at !== null
                && CarbonImmutable::parse($row->expired_at)->isPast()
            ) {
                $d['status'] = 'EXPIRED';
            }

            $this->apply((int) $row->id, $d);
        } catch (\Throwable $e) {
            report($e);
        }

        return $row->refresh();
    }

    /**
     * Batalkan pembayaran pending milik pelanggan. Kebenaran status selalu dibaca
     * ulang dari gateway: bila ternyata sudah dibayar, pembayaran dikreditkan.
     */
    public function cancel(TripayPayment $row): TripayPayment
    {
        if ($row->status !== TripayPayment::PENDING) {
            return $row;
        }

        if (filled($row->tripay_reference) && $this->canCancelRemotely()) {
            try {
                $this->remoteCancel($row);
            } catch (\Throwable $e) {
                report($e);
            }

            try {
                $this->apply((int) $row->id, $this->remoteDetail($row));
            } catch (\Throwable $e) {
                report($e);
            }

            $row->refresh();

            if ($row->status === TripayPayment::PENDING) {
                Log::warning('Gateway belum mengonfirmasi pembatalan. Pembayaran ditutup di sistem; callback PAID tetap dikreditkan.', [
                    'tripay_payment_id' => $row->id,
                ]);

                $row->update([
                    'status' => TripayPayment::FAILED,
                    'open_customer_id' => null,
                ]);
                $row->refresh();
            }

            return $row;
        }

        $row->update([
            'status' => TripayPayment::FAILED,
            'open_customer_id' => null,
        ]);

        return $row->refresh();
    }

    /**
     * Memeriksa pembayaran pending ke Tripay (jaring pengaman callback hilang).
     */
    public function reconcile(): int
    {
        $processed = 0;

        $rows = TripayPayment::where('status', TripayPayment::PENDING)
            ->where('gateway', $this->gateway())
            ->where('created_at', '<', now()->subMinutes(10))
            ->orderBy('id')
            ->limit(200)
            ->get();

        foreach ($rows as $row) {
            try {
                if (blank($row->tripay_reference)) {
                    $row->update([
                        'status' => TripayPayment::FAILED,
                        'open_customer_id' => null,
                    ]);
                    $processed++;

                    continue;
                }

                $d = $this->remoteDetail($row);

                if (
                    strtoupper((string) ($d['status'] ?? '')) === 'UNPAID'
                    && $row->expired_at !== null
                    && CarbonImmutable::parse($row->expired_at)->isPast()
                ) {
                    $d['status'] = 'EXPIRED';
                }

                $this->apply((int) $row->id, $d);
                $processed++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $processed;
    }

    /**
     * @param  array<string, mixed>  $d
     */
    private function settle(TripayPayment $row, array $d): bool
    {
        $reference = (string) ($d['reference'] ?? '');
        $total = (int) ($d['total_amount'] ?? $d['amount'] ?? 0);
        $fee = (int) ($d['fee_customer'] ?? $row->fee_customer);

        if (
            $reference !== ''
            && $row->tripay_reference !== null
            && $row->tripay_reference !== $reference
        ) {
            Log::critical('Reference Tripay tidak cocok dengan data tersimpan.', [
                'tripay_payment_id' => $row->id,
            ]);

            return false;
        }

        if ($total < (int) $row->amount) {
            Log::critical('Nominal Tripay kurang dari nominal tersimpan. Tidak dikredit.', [
                'tripay_payment_id' => $row->id,
                'expected' => $row->amount,
                'received' => $total,
            ]);

            $row->update(['raw_callback' => $d]);

            return false;
        }

        $paidTs = isset($d['paid_at']) && is_numeric($d['paid_at']) ? (int) $d['paid_at'] : null;
        $paidAt = $paidTs ? CarbonImmutable::createFromTimestamp($paidTs) : CarbonImmutable::now();
        $paidOn = $paidAt->setTimezone(InvoicePeriod::TZ)->startOfDay();
        $today = InvoicePeriod::today();

        if ($paidOn->gt($today)) {
            $paidOn = $today;
        }

        $channel = $this->channel($row->method_code);
        $ref = $reference !== '' ? $reference : (string) ($row->tripay_reference ?? $row->merchant_ref);

        $receipt = $this->ledger->receiveGateway(
            (int) $row->customer_id,
            [
                'request_key' => $row->request_uuid,
                'amount' => (int) $row->amount,
                'paid_on' => $paidOn->format('Y-m-d'),
                'method' => (string) $channel['method'],
                'reference' => $ref,
                'priority_ids' => $row->priority_ids ?? [],
            ],
            $row->kind
        );

        $row->update([
            'status' => TripayPayment::PAID,
            'open_customer_id' => null,
            'tripay_reference' => $reference !== '' ? $reference : $row->tripay_reference,
            'fee_customer' => $fee,
            'total_amount' => $total,
            'paid_at' => $paidAt,
            'receipt_id' => $receipt->id,
            'raw_callback' => $d,
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $d
     */
    private function close(TripayPayment $row, string $status, array $d): bool
    {
        $row->update([
            'status' => $status,
            'open_customer_id' => null,
            'raw_callback' => $d,
        ]);

        return true;
    }

    protected function gateway(): string
    {
        return 'tripay';
    }

    protected function canCancelRemotely(): bool
    {
        return false;
    }

    protected function remoteCancel(TripayPayment $row): void {}

    /**
     * @return array<string, mixed>
     */
    protected function remoteCreate(Customer $customer, TripayPayment $payment): array
    {
        return $this->client->createTransaction($this->payload($customer, $payment));
    }

    /**
     * @return array<string, mixed>
     */
    protected function remoteDetail(TripayPayment $row): array
    {
        return $this->client->detail((string) $row->tripay_reference);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Customer $customer, TripayPayment $payment): array
    {
        $phone = WhatsAppMessage::phone($customer->whatsapp);

        if ($phone !== null && str_starts_with($phone, '62')) {
            $phone = '0'.substr($phone, 2);
        }

        $callback = config('tripay.callback_url');

        $payload = [
            'method' => $payment->method_code,
            'merchant_ref' => $payment->merchant_ref,
            'amount' => (int) $payment->amount,
            'customer_name' => mb_substr((string) $customer->name, 0, 100),
            'customer_email' => Str::lower($customer->code).'@'.(string) config('tripay.email_domain'),
            'order_items' => [[
                'sku' => $payment->kind === 'deposit' ? 'TITIP-SALDO' : 'TAGIHAN-INTERNET',
                'name' => ($payment->kind === 'deposit' ? 'Titip saldo ' : 'Pembayaran internet ').$customer->code,
                'price' => (int) $payment->amount,
                'quantity' => 1,
            ]],
            'callback_url' => is_string($callback) && $callback !== ''
                ? $callback
                : url('/webhooks/tripay'),
            'expired_time' => $payment->expired_at !== null
                ? CarbonImmutable::parse($payment->expired_at)->getTimestamp()
                : null,
        ];

        if ($phone !== null) {
            $payload['customer_phone'] = $phone;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function channel(string $code): array
    {
        $channels = $this->channels();

        if (! isset($channels[$code]) || ! is_array($channels[$code])) {
            $this->fail('Metode pembayaran tidak tersedia.');
        }

        return $channels[$code];
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
