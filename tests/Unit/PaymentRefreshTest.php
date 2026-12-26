<?php

use App\Models\TripayPayment;
use App\Services\MidtransPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

beforeEach(function () {
    config()->set('payments.gateway', 'midtrans');
    config()->set('midtrans.mode', 'sandbox');
    config()->set('midtrans.server_key', 'SB-Mid-server-test');

    $this->payer = $this->ledgerCustomer();

    $this->makePayment = function () {
        Http::fake([
            '*/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'tx-1',
                'actions' => [['name' => 'generate-qr-code', 'url' => 'https://qr.test/1']],
            ]),
        ]);

        return app(MidtransPayments::class)->create($this->payer, 'payment', 100000, 'QRIS');
    };

    $this->fakeStatus = function (TripayPayment $payment, string $status) {
        Http::fake([
            '*/status' => Http::response([
                'status_code' => '200',
                'transaction_status' => $status,
                'fraud_status' => 'accept',
                'order_id' => $payment->merchant_ref,
                'transaction_id' => 'tx-1',
                'gross_amount' => number_format((int) $payment->total_amount, 2, '.', ''),
                'settlement_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            ]),
        ]);
    };

    $this->statusCalls = fn () => collect(Http::recorded())
        ->filter(fn ($pair) => str_contains($pair[0]->url(), '/status'))
        ->count();
});

test('refresh mengkredit pembayaran yang sudah settlement di Midtrans', function () {
    $invoice = $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    ($this->fakeStatus)($payment, 'settlement');

    $fresh = app(MidtransPayments::class)->refresh($payment);

    expect($fresh->status)->toBe('paid')
        ->and($fresh->receipt_id)->not->toBeNull()
        ->and($invoice->fresh()->paid_amount)->toBe(100000);
});

test('refresh membatasi pemanggilan API sekali tiap beberapa detik', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    ($this->fakeStatus)($payment, 'pending');

    app(MidtransPayments::class)->refresh($payment);
    app(MidtransPayments::class)->refresh($payment);

    expect(($this->statusCalls)())->toBe(1)
        ->and($payment->fresh()->status)->toBe('pending');
});

test('refresh menutup pembayaran belum dibayar yang sudah lewat batas', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    DB::table('tripay_payments')->where('id', $payment->id)->update(['expired_at' => now()->subMinute()]);
    ($this->fakeStatus)($payment, 'pending');

    $fresh = app(MidtransPayments::class)->refresh($payment->fresh());

    expect($fresh->status)->toBe('expired')
        ->and($fresh->open_customer_id)->toBeNull();
});

test('refresh tidak menyentuh pembayaran milik gateway lain', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    DB::table('tripay_payments')->where('id', $payment->id)->update(['gateway' => 'tripay']);
    ($this->fakeStatus)($payment, 'settlement');

    $fresh = app(MidtransPayments::class)->refresh($payment->fresh());

    expect($fresh->status)->toBe('pending')
        ->and(($this->statusCalls)())->toBe(0);
});

test('cancel membatalkan pembayaran di Midtrans dan membuka kunci pelanggan', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    Http::fake(['*/cancel' => Http::response(['status_code' => '200', 'transaction_status' => 'cancel'])]);
    ($this->fakeStatus)($payment, 'cancel');

    $fresh = app(MidtransPayments::class)->cancel($payment);

    expect($fresh->status)->toBe(TripayPayment::FAILED)
        ->and($fresh->open_customer_id)->toBeNull();
});

test('cancel tidak membatalkan pembayaran yang ternyata sudah dibayar', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    Http::fake([
        '*/cancel' => Http::response(['status_code' => '412', 'status_message' => 'Transaction status cannot be updated.'], 412),
        '*/expire' => Http::response(['status_code' => '412', 'status_message' => 'Transaction status cannot be updated.'], 412),
    ]);
    ($this->fakeStatus)($payment, 'settlement');

    $fresh = app(MidtransPayments::class)->cancel($payment);

    expect($fresh->status)->toBe(TripayPayment::PAID);
});

test('cancel menutup pembayaran di sistem bila gateway tidak mengonfirmasi', function () {
    $this->ledgerInvoice($this->payer, 150000);
    $payment = ($this->makePayment)();
    Http::fake([
        '*/cancel' => Http::response(['status_code' => '500'], 500),
        '*/expire' => Http::response(['status_code' => '500'], 500),
    ]);
    ($this->fakeStatus)($payment, 'pending');

    $fresh = app(MidtransPayments::class)->cancel($payment);

    expect($fresh->status)->toBe(TripayPayment::FAILED)
        ->and($fresh->open_customer_id)->toBeNull();
});
