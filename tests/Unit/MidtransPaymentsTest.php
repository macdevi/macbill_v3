<?php

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\TripayPayment;
use App\Services\MidtransPayments;
use App\Services\PaymentGateway;
use App\Services\TripayPayments;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

beforeEach(function () {
    config()->set('payments.gateway', 'midtrans');
    config()->set('midtrans.mode', 'sandbox');
    config()->set('midtrans.server_key', 'SB-Mid-server-abc');
    config()->set('midtrans.signature_key', 'sig-secret');
    config()->set('midtrans.notification_url', null);
    config()->set('midtrans.channels.QRIS.fee_percent', 0.7);
    config()->set('midtrans.channels.QRIS.fee_flat', 0);
    config()->set('midtrans.channels.ALFAMART.fee_percent', 0);
    config()->set('midtrans.channels.ALFAMART.fee_flat', 2500);

    $this->customer = $this->ledgerCustomer();

    $this->statusBody = fn (TripayPayment $p, string $ts = 'settlement', string $code = '200', ?int $gross = null) => [
        'status_code' => $code,
        'order_id' => $p->merchant_ref,
        'transaction_id' => $p->tripay_reference,
        'gross_amount' => number_format($gross ?? $p->total_amount, 2, '.', ''),
        'transaction_status' => $ts,
        'fraud_status' => 'accept',
        'settlement_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
    ];

    $this->fakeMidtrans = function (array $statuses = []) {
        $n = 0;

        $fakes = [
            '*/v2/charge' => function ($request) use (&$n) {
                $n++;
                $store = $request['payment_type'] === 'cstore';

                return Http::response(array_filter([
                    'status_code' => '201',
                    'status_message' => 'ok',
                    'transaction_id' => 'trx-'.$n,
                    'order_id' => $request['transaction_details']['order_id'],
                    'gross_amount' => $request['transaction_details']['gross_amount'].'.00',
                    'payment_type' => $request['payment_type'],
                    'transaction_status' => 'pending',
                    'payment_code' => $store ? 'ALFA99887766' : null,
                    'store' => $store ? 'alfamart' : null,
                    'actions' => $store ? null : [[
                        'name' => 'generate-qr-code',
                        'method' => 'GET',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/trx-'.$n.'/qr-code',
                    ]],
                ], fn ($v) => $v !== null));
            },
        ];

        if ($statuses) {
            $sequence = Http::sequence();

            foreach ($statuses as $body) {
                $sequence->push($body);
            }

            $fakes['*/v2/*/status'] = $sequence;
        }

        Http::fake($fakes);
    };

    $this->createPayment = fn (int $amount = 100000, string $channel = 'QRIS', string $kind = 'payment') => app(MidtransPayments::class)->create(
        $this->customer, $kind, $amount, $channel
    );

    $this->notify = function (TripayPayment $p, array $extra = [], ?string $key = null) {
        $body = array_replace([
            'order_id' => $p->merchant_ref,
            'status_code' => '200',
            'gross_amount' => number_format($p->total_amount, 2, '.', ''),
            'transaction_status' => 'settlement',
        ], $extra);

        $body['signature_key'] = $extra['signature_key'] ?? hash(
            'sha512',
            $body['order_id'].$body['status_code'].$body['gross_amount'].($key ?? 'sig-secret')
        );

        return $this->postJson('/webhooks/midtrans', $body);
    };
});

test('gateway dipilih dari konfigurasi', function () {
    expect(PaymentGateway::service())->toBeInstanceOf(MidtransPayments::class);

    config()->set('payments.gateway', 'tripay');

    expect(PaymentGateway::service())->not->toBeInstanceOf(MidtransPayments::class)
        ->and(PaymentGateway::service())->toBeInstanceOf(TripayPayments::class);
});

test('QRIS dibuat dengan fee pelanggan dihitung maju dan kedaluwarsa 60 menit', function () {
    ($this->fakeMidtrans)();
    $this->ledgerInvoice($this->customer, 150000);

    $payment = ($this->createPayment)(100000);

    expect($payment->gateway)->toBe('midtrans')
        ->and($payment->status)->toBe('pending')
        ->and($payment->tripay_reference)->toBe('trx-1')
        ->and($payment->amount)->toBe(100000)
        ->and($payment->fee_customer)->toBe(705)
        ->and($payment->total_amount)->toBe(100705)
        ->and($payment->qr_url)->toBe('https://api.sandbox.midtrans.com/v2/qris/trx-1/qr-code')
        ->and($payment->pay_code)->toBeNull()
        ->and((int) round(now()->diffInMinutes($payment->expired_at, false)))->toBeBetween(59, 60);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-abc:'))
        && $request['payment_type'] === 'qris'
        && $request['transaction_details']['gross_amount'] === 100705
        && $request['custom_expiry']['expiry_duration'] === 60
        && $request['custom_expiry']['unit'] === 'minute'
        && collect($request['item_details'])->sum(fn ($i) => $i['price'] * $i['quantity']) === 100705
        && $request['customer_details']['email'] === strtolower($this->customer->code).'@macdev.my.id');
});

test('minimarket memakai fee flat, kode bayar, dan kedaluwarsa 6 jam', function () {
    ($this->fakeMidtrans)();
    $this->ledgerInvoice($this->customer, 150000);

    $payment = ($this->createPayment)(100000, 'ALFAMART');

    expect($payment->fee_customer)->toBe(2500)
        ->and($payment->total_amount)->toBe(102500)
        ->and($payment->pay_code)->toBe('ALFA99887766')
        ->and($payment->qr_url)->toBeNull()
        ->and((int) round(now()->diffInMinutes($payment->expired_at, false)))->toBeBetween(359, 360);

    Http::assertSent(fn ($request) => $request['payment_type'] === 'cstore'
        && $request['cstore']['store'] === 'alfamart'
        && $request['custom_expiry']['expiry_duration'] === 360);
});

test('header override notifikasi dikirim jika URL diatur', function () {
    config()->set('midtrans.notification_url', 'https://staging.example.test/webhooks/midtrans');
    ($this->fakeMidtrans)();
    $this->ledgerInvoice($this->customer, 150000);

    ($this->createPayment)(100000);

    Http::assertSent(fn ($request) => $request->hasHeader(
        'X-Override-Notification', 'https://staging.example.test/webhooks/midtrans'
    ));
});

test('nominal di luar batas channel ditolak tanpa memanggil Midtrans', function () {
    Http::fake();
    $this->ledgerInvoice($this->customer, 150000);

    expect(fn () => ($this->createPayment)(500, 'QRIS'))->toThrow(ValidationException::class);
    expect(fn () => ($this->createPayment)(5000, 'ALFAMART'))->toThrow(ValidationException::class);

    Http::assertNothingSent();
    expect(TripayPayment::count())->toBe(0);
});

test('charge ditolak Midtrans menandai upaya gagal dan membuka kunci', function () {
    Http::fake([
        '*/v2/charge' => Http::sequence()
            ->push(['status_code' => '400', 'status_message' => 'validation error'])
            ->push([
                'status_code' => '201',
                'transaction_id' => 'trx-ok',
                'transaction_status' => 'pending',
                'actions' => [['name' => 'generate-qr-code', 'url' => 'https://example.test/qr']],
            ]),
    ]);
    $this->ledgerInvoice($this->customer, 150000);

    expect(fn () => ($this->createPayment)(100000))->toThrow(ValidationException::class);

    $failed = TripayPayment::firstOrFail();
    expect($failed->status)->toBe('failed')->and($failed->open_customer_id)->toBeNull();

    expect(($this->createPayment)(100000)->status)->toBe('pending');
});

test('notifikasi settlement mengkredit hanya nilai pokok dan fee tidak masuk ledger', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)([]);
    $payment = ($this->createPayment)(100000);

    ($this->fakeMidtrans)([($this->statusBody)($payment)]);

    ($this->notify)($payment)->assertOk()->assertJson(['success' => true]);

    $payment->refresh();
    $receipt = BillingReceipt::firstOrFail();

    expect($payment->status)->toBe('paid')
        ->and($payment->receipt_id)->toBe($receipt->id)
        ->and($payment->fee_customer)->toBe(705)
        ->and($payment->open_customer_id)->toBeNull()
        ->and($receipt->amount)->toBe(100000)
        ->and($receipt->method)->toBe('qris')
        ->and((int) DB::table('invoices')->where('customer_id', $this->customer->id)->value('paid_amount'))->toBe(100000);
});

test('notifikasi berulang tidak menggandakan penerimaan', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    $settle = ($this->statusBody)($payment);
    ($this->fakeMidtrans)([$settle, $settle]);

    ($this->notify)($payment)->assertOk();
    ($this->notify)($payment)->assertOk();

    expect(BillingReceipt::count())->toBe(1);
});

test('signature salah ditolak tanpa menghubungi Midtrans', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    ($this->notify)($payment, [], 'kunci-salah')->assertStatus(401);
    ($this->notify)($payment, ['signature_key' => 'palsu'])->assertStatus(401);

    expect($payment->refresh()->status)->toBe('pending')
        ->and(BillingReceipt::count())->toBe(0);

    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/status'));
});

test('status API menjadi sumber kebenaran jika notifikasi tidak sesuai', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    ($this->fakeMidtrans)([($this->statusBody)($payment, 'pending', '201')]);

    ($this->notify)($payment)->assertOk();

    expect($payment->refresh()->status)->toBe('pending')
        ->and(BillingReceipt::count())->toBe(0);
});

test('nominal dari Midtrans yang berbeda tidak dikredit', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    ($this->fakeMidtrans)([($this->statusBody)($payment, 'settlement', '200', 90000)]);

    ($this->notify)($payment)->assertStatus(422);

    expect($payment->refresh()->status)->toBe('pending')
        ->and(BillingReceipt::count())->toBe(0);
});

test('order tidak dikenal diabaikan dengan 200', function () {
    Http::fake();

    $this->postJson('/webhooks/midtrans', [
        'order_id' => 'ORDER-LAIN',
        'status_code' => '200',
        'gross_amount' => '10000.00',
        'transaction_status' => 'settlement',
        'signature_key' => hash('sha512', 'ORDER-LAIN'.'200'.'10000.00'.'sig-secret'),
    ])->assertOk();

    Http::assertNothingSent();
});

test('pembayaran setelah expired tetap dicatat', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    ($this->fakeMidtrans)([
        ($this->statusBody)($payment, 'expire', '407'),
        ($this->statusBody)($payment),
    ]);

    ($this->notify)($payment, ['transaction_status' => 'expire', 'status_code' => '407'])->assertOk();
    expect($payment->refresh()->status)->toBe('expired');

    ($this->notify)($payment)->assertOk();

    expect($payment->refresh()->status)->toBe('paid')
        ->and(BillingReceipt::count())->toBe(1);
});

test('rekonsiliasi mengkredit pembayaran yang notifikasinya hilang', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    DB::table('tripay_payments')->update(['created_at' => now()->subMinutes(20)]);
    ($this->fakeMidtrans)([($this->statusBody)($payment)]);

    expect(app(MidtransPayments::class)->reconcile())->toBe(1);

    expect($payment->refresh()->status)->toBe('paid')
        ->and(BillingReceipt::count())->toBe(1);
});

test('rekonsiliasi menutup pembayaran pending yang sudah lewat batas', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    $payment = ($this->createPayment)(100000);

    DB::table('tripay_payments')->update([
        'created_at' => now()->subMinutes(90),
        'expired_at' => now()->subMinutes(30),
    ]);
    ($this->fakeMidtrans)([($this->statusBody)($payment, 'pending', '201')]);

    app(MidtransPayments::class)->reconcile();

    expect($payment->refresh()->status)->toBe('expired')
        ->and($payment->open_customer_id)->toBeNull();
});

test('rekonsiliasi Midtrans tidak menyentuh pembayaran gateway lain', function () {
    $this->ledgerInvoice($this->customer, 150000);
    ($this->fakeMidtrans)();
    ($this->createPayment)(100000);

    DB::table('tripay_payments')->update([
        'created_at' => now()->subMinutes(20),
        'gateway' => 'tripay',
    ]);

    Http::fake();

    expect(app(MidtransPayments::class)->reconcile())->toBe(0);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/status'));
});

test('portal membuat pembayaran lewat Midtrans saat gateway dipilih', function () {
    ($this->fakeMidtrans)();
    $this->ledgerInvoice($this->customer, 150000);

    DB::table('customers')->where('id', $this->customer->id)->update([
        'pppoe_password' => Crypt::encryptString('rahasia-123'),
        'service_status' => 'active',
    ]);

    $session = ['portal_customer_id' => $this->customer->id, 'portal_last_activity' => time()];

    $this->withSession($session)->get(route('portal.pay'))
        ->assertOk()
        ->assertSee('QRIS')
        ->assertSee('Indomaret')
        ->assertSee('Alfamart / Alfamidi');

    $this->withSession($session)->post(route('portal.pay.store'), [
        'kind' => 'payment',
        'amount' => '100000',
        'channel' => 'QRIS',
    ])->assertRedirect();

    $payment = TripayPayment::firstOrFail();
    expect($payment->gateway)->toBe('midtrans');

    $this->withSession($session)->get(route('portal.payments.show', $payment->id))
        ->assertOk()
        ->assertSee('Rp100.705')
        ->assertSee('https://api.sandbox.midtrans.com/v2/qris/trx-1/qr-code', false);
});

test('pelanggan stopped tidak bisa membuat pembayaran Midtrans', function () {
    Http::fake();
    $this->ledgerInvoice($this->customer, 150000);

    DB::table('customers')->where('id', $this->customer->id)->update(['service_status' => 'stopped']);
    $this->customer = Customer::findOrFail($this->customer->id);

    expect(fn () => ($this->createPayment)(100000))->toThrow(ValidationException::class);

    Http::assertNothingSent();
});
