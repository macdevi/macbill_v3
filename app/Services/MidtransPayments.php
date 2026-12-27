<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\TripayPayment;
use App\Services\Midtrans\MidtransClient;
use App\Services\Tripay\TripayClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Gateway Midtrans (Core API). Memakai alur, tabel, dan ledger yang sama
 * dengan TripayPayments; hanya komunikasi ke gateway yang berbeda.
 */
class MidtransPayments extends TripayPayments
{
    public function __construct(
        TripayClient $tripay,
        BillingLedger $ledger,
        private MidtransClient $midtrans
    ) {
        parent::__construct($tripay, $ledger);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function channels(): array
    {
        $channels = config('midtrans.channels');

        if (! is_array($channels)) {
            return [];
        }

        $fees = \App\Services\PaymentSettings::feeOverrides();

        return array_map(function ($channel) use ($fees) {
            $o = $fees[$channel['method'] ?? ''] ?? null;

            if (is_array($o) && isset($o['percent'], $o['flat'])) {
                $channel['fee_percent'] = (float) $o['percent'];
                $channel['fee_flat'] = (int) $o['flat'];
            }

            return $channel;
        }, array_filter($channels, fn ($channel) => (bool) ($channel['enabled'] ?? true)));
    }

    /**
     * Notifikasi Midtrans: verifikasi signature di body, lalu status dibaca ulang
     * dari API (mengatasi notifikasi terbalik urutan atau palsu).
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function handleCallback(string $rawBody, ?string $signature): array
    {
        $n = json_decode($rawBody, true);

        if (! is_array($n)) {
            return ['status' => 400, 'body' => ['success' => false, 'message' => 'Invalid payload']];
        }

        if (! $this->midtrans->verifyNotification($n)) {
            return ['status' => 401, 'body' => ['success' => false, 'message' => 'Invalid signature']];
        }

        $orderId = (string) $n['order_id'];

        $payment = TripayPayment::where('merchant_ref', $orderId)
            ->where('gateway', $this->gateway())
            ->first();

        if (! $payment) {
            Log::warning('Notifikasi Midtrans untuk order_id tidak dikenal.', ['order_id' => $orderId]);

            return ['status' => 200, 'body' => ['success' => true, 'message' => 'Ignored']];
        }

        try {
            $d = $this->normalize($this->midtrans->status($orderId), $payment);

            if (! $this->amountMatches($d, $payment)) {
                return ['status' => 422, 'body' => ['success' => false, 'message' => 'Mismatch']];
            }

            $this->apply((int) $payment->id, $d);
        } catch (\Throwable $e) {
            report($e);

            return ['status' => 500, 'body' => ['success' => false, 'message' => 'Processing error']];
        }

        return ['status' => 200, 'body' => ['success' => true]];
    }

    protected function gateway(): string
    {
        return 'midtrans';
    }

    protected function canCancelRemotely(): bool
    {
        return true;
    }

    protected function remoteCancel(TripayPayment $row): void
    {
        $order = (string) $row->merchant_ref;

        try {
            $this->midtrans->cancel($order);
        } catch (\Throwable $e) {
            report($e);

            $this->midtrans->expire($order);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function remoteCreate(Customer $customer, TripayPayment $payment): array
    {
        $channel = $this->channels()[$payment->method_code] ?? [];
        $amount = (int) $payment->amount;
        $fee = $this->fee($channel, $amount);
        $gross = $amount + $fee;
        $isDeposit = $payment->kind === 'deposit';

        $phone = WhatsAppMessage::phone($customer->whatsapp);

        $items = [[
            'id' => $isDeposit ? 'TITIP-SALDO' : 'TAGIHAN-INTERNET',
            'price' => $amount,
            'quantity' => 1,
            'name' => mb_substr(($isDeposit ? 'Titip saldo ' : 'Pembayaran internet ').$customer->code, 0, 50),
        ]];

        if ($fee > 0) {
            $items[] = [
                'id' => 'BIAYA-LAYANAN',
                'price' => $fee,
                'quantity' => 1,
                'name' => 'Biaya layanan pembayaran',
            ];
        }

        $payload = [
            'payment_type' => (string) ($channel['payment_type'] ?? ''),
            'transaction_details' => [
                'order_id' => $payment->merchant_ref,
                'gross_amount' => $gross,
            ],
            'item_details' => $items,
            'customer_details' => array_filter([
                'first_name' => mb_substr((string) $customer->name, 0, 100),
                'email' => strtolower((string) $customer->code).'@'.(string) config('midtrans.email_domain'),
                'phone' => $phone,
            ]),
            'custom_expiry' => [
                'order_time' => CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                'expiry_duration' => (int) ($channel['expire_minutes'] ?? 60),
                'unit' => 'minute',
            ],
        ];

        if ($payload['payment_type'] === 'cstore') {
            $payload['cstore'] = ['store' => (string) ($channel['store'] ?? '')];
        }

        if ($payload['payment_type'] === 'bank_transfer') {
            $payload['bank_transfer'] = ['bank' => (string) ($channel['bank'] ?? '')];
        }

        $response = $this->midtrans->charge($payload);

        $qr = null;
        $actions = $response['actions'] ?? [];

        if (is_array($actions)) {
            foreach ($actions as $action) {
                if (is_array($action) && ($action['name'] ?? null) === 'generate-qr-code') {
                    $qr = (string) ($action['url'] ?? '');
                }
            }
        }

        return [
            'reference' => (string) ($response['transaction_id'] ?? ''),
            'fee_customer' => $fee,
            'pay_code' => ($v = $response['va_numbers'][0]['va_number'] ?? $response['payment_code'] ?? null) !== null ? (string) $v : null,
            'qr_url' => $qr !== '' ? $qr : null,
            'checkout_url' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function remoteDetail(TripayPayment $row): array
    {
        $d = $this->normalize($this->midtrans->status((string) $row->merchant_ref), $row);

        if (! $this->amountMatches($d, $row)) {
            throw new \RuntimeException('Nominal Midtrans tidak cocok untuk pembayaran '.$row->id);
        }

        return $d;
    }

    /**
     * Terjemahkan status Midtrans ke bentuk yang dipahami TripayPayments::apply().
     *
     * @param  array<string, mixed>  $n
     * @return array<string, mixed>
     */
    private function normalize(array $n, TripayPayment $row): array
    {
        $ts = (string) ($n['transaction_status'] ?? '');
        $code = (string) ($n['status_code'] ?? '');
        $fraud = (string) ($n['fraud_status'] ?? 'accept');

        $status = match (true) {
            in_array($ts, ['settlement', 'capture'], true) && $code === '200' && $fraud === 'accept' => 'PAID',
            $ts === 'expire' => 'EXPIRED',
            in_array($ts, ['cancel', 'deny', 'failure'], true) => 'FAILED',
            in_array($ts, ['refund', 'partial_refund', 'chargeback', 'partial_chargeback'], true) => 'REFUND',
            default => 'UNPAID',
        };

        $paidAt = null;

        if (isset($n['settlement_time']) && is_string($n['settlement_time'])) {
            try {
                $paidAt = CarbonImmutable::parse($n['settlement_time'], 'Asia/Jakarta')->getTimestamp();
            } catch (\Throwable) {
                $paidAt = null;
            }
        }

        return [
            'status' => $status,
            'reference' => (string) ($n['transaction_id'] ?? ''),
            'merchant_ref' => (string) ($n['order_id'] ?? ''),
            'total_amount' => (int) round((float) ($n['gross_amount'] ?? 0)),
            'fee_customer' => (int) $row->fee_customer,
            'paid_at' => $paidAt,
            'raw_status' => $ts,
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     */
    private function amountMatches(array $d, TripayPayment $row): bool
    {
        if ($d['status'] !== 'PAID') {
            return true;
        }

        if ((int) $d['total_amount'] === (int) $row->total_amount) {
            return true;
        }

        Log::critical('Nominal Midtrans tidak sama dengan nominal tagihan. Tidak dikredit.', [
            'payment_id' => $row->id,
            'expected' => $row->total_amount,
            'received' => $d['total_amount'],
        ]);

        return false;
    }

    /**
     * Fee ditanggung pelanggan: Midtrans memotong persen dari total yang dibayar,
     * jadi total dihitung maju agar nilai pokok tetap utuh.
     *
     * @param  array<string, mixed>  $channel
     */
    private function fee(array $channel, int $amount): int
    {
        $percent = min(max((float) ($channel['fee_percent'] ?? 0), 0.0), 20.0);
        $flat = max((int) ($channel['fee_flat'] ?? 0), 0);

        $gross = (int) ceil(($amount + $flat) / (1 - $percent / 100));

        return max($gross - $amount, 0);
    }
}
