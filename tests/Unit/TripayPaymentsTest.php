<?php

use App\Http\Middleware\IdleLock;
use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\TripayPayment;
use App\Services\BillingLedger;
use App\Services\TripayPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

beforeEach(function () {
    config()->set('tripay.mode', 'sandbox');
    config()->set('tripay.merchant_code', 'T1234');
    config()->set('tripay.api_key', 'api-key');
    config()->set('tripay.private_key', 'priv-key');

    $this->ledgerCustomer = $this->ledgerCustomer();

    $this->fakeTripay = function (int $fee = 750) {
        $n = 0;

        Http::fake([
            '*/transaction/create' => function () use (&$n, $fee) {
                $n++;
                $reference = 'T000100000000000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);

                return Http::response([
                    'success' => true,
                    'data' => [
                        'reference' => $reference,
                        'fee_customer' => $fee,
                        'qr_url' => 'https://tripay.co.id/qr/'.$n,
                        'checkout_url' => 'https://tripay.co.id/checkout/'.$reference,
                    ],
                ]);
            },
        ]);
    };

    $this->createPayment = fn (int $amount = 100000, string $channel = 'QRIS2', string $kind = 'payment', array $priority = []) => app(TripayPayments::class)->create(
        $this->ledgerCustomer, $kind, $amount, $channel, $priority
    );

    $this->callback = function (TripayPayment $payment, array $extra = [], ?string $signature = null) {
        $raw = json_encode(array_replace([
            'reference' => $payment->tripay_reference,
            'merchant_ref' => $payment->merchant_ref,
            'payment_method_code' => $payment->method_code,
            'total_amount' => $payment->amount + 750,
            'fee_merchant' => 0,
            'fee_customer' => 750,
            'is_closed_payment' => 1,
            'status' => 'PAID',
            'paid_at' => time(),
        ], $extra));

        return $this->call('POST', '/webhooks/tripay', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $signature ?? hash_hmac('sha256', (string) $raw, 'priv-key'),
        ], (string) $raw);
    };
});

test('pembayaran dibuat pending dengan fee pelanggan dan masa berlaku QRIS 60 menit', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);

    $payment = ($this->createPayment)();

    expect($payment->status)->toBe('pending')
        ->and($payment->tripay_reference)->toBe('T0001000000000000001')
        ->and($payment->amount)->toBe(100000)
        ->and($payment->fee_customer)->toBe(750)
        ->and($payment->total_amount)->toBe(100750)
        ->and($payment->open_customer_id)->toBe($this->ledgerCustomer->id)
        ->and($payment->qr_url)->toBe('https://tripay.co.id/qr/1')
        ->and((int) round(now()->diffInMinutes($payment->expired_at, false)))->toBeBetween(59, 60);
});

test('masa berlaku minimarket 6 jam', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);

    $payment = ($this->createPayment)(100000, 'ALFAMART');

    expect((int) round(now()->diffInMinutes($payment->expired_at, false)))->toBeBetween(359, 360);
});

test('request ke Tripay membawa nominal pokok tanpa fee dan email placeholder', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);

    ($this->createPayment)(100000);

    Http::assertSent(fn ($request) => $request['amount'] == 100000
        && $request['method'] === 'QRIS2'
        && $request['customer_email'] === strtolower($this->ledgerCustomer->code).'@macdev.my.id'
        && $request['order_items'][0]['price'] == 100000);
});

test('upaya kedua ditolak selama masih ada pembayaran pending', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);

    ($this->createPayment)();

    expect(fn () => ($this->createPayment)())->toThrow(ValidationException::class);

    expect(TripayPayment::count())->toBe(1);
});

test('nominal di bawah batas channel ditolak tanpa memanggil Tripay', function () {
    Http::fake();
    $this->ledgerInvoice($this->ledgerCustomer);

    expect(fn () => ($this->createPayment)(500, 'QRIS2'))->toThrow(ValidationException::class);
    expect(fn () => ($this->createPayment)(5000, 'ALFAMART'))->toThrow(ValidationException::class);

    Http::assertNothingSent();
    expect(TripayPayment::count())->toBe(0);
});

test('pelanggan stopped atau pending tidak boleh membuat pembayaran', function () {
    Http::fake();
    $this->ledgerInvoice($this->ledgerCustomer);

    foreach (['stopped', 'pending'] as $status) {
        DB::table('customers')->where('id', $this->ledgerCustomer->id)
            ->update(['service_status' => $status]);

        $this->ledgerCustomer = Customer::findOrFail($this->ledgerCustomer->id);

        expect(fn () => ($this->createPayment)())->toThrow(ValidationException::class);
    }

    Http::assertNothingSent();
});

test('bayar tagihan ditolak jika tidak ada invoice', function () {
    Http::fake();

    expect(fn () => ($this->createPayment)(50000))->toThrow(ValidationException::class);

    Http::assertNothingSent();
    expect(TripayPayment::count())->toBe(0);
});

test('bayar melebihi sisa tagihan diterima dan kelebihannya menjadi saldo titip', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);

    $payment = ($this->createPayment)(200000);

    expect($payment->kind)->toBe('payment')
        ->and($payment->amount)->toBe(200000)
        ->and($payment->status)->toBe('pending');

    ($this->callback)($payment)->assertOk();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->fresh()->paid_amount)->toBe(150000)
        ->and(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(50000)
        ->and(BillingReceipt::firstOrFail()->amount)->toBe(200000);
});

test('titip saldo boleh tanpa invoice', function () {
    ($this->fakeTripay)();

    $payment = ($this->createPayment)(50000, 'QRIS2', 'deposit');

    expect($payment->kind)->toBe('deposit')
        ->and($payment->status)->toBe('pending');
});

test('gagal menghubungi Tripay menandai upaya gagal dan membuka kunci', function () {
    Http::fake([
        '*/transaction/create' => Http::sequence()
            ->push(['success' => false, 'message' => 'x'], 500)
            ->push([
                'success' => true,
                'data' => ['reference' => 'T0001000000000000009', 'fee_customer' => 750],
            ]),
    ]);
    $this->ledgerInvoice($this->ledgerCustomer);

    expect(fn () => ($this->createPayment)())->toThrow(ValidationException::class);

    $payment = TripayPayment::firstOrFail();

    expect($payment->status)->toBe('failed')
        ->and($payment->open_customer_id)->toBeNull();

    expect(($this->createPayment)()->status)->toBe('pending');
});

test('callback PAID mengkredit ledger sekali dan idempoten', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment)->assertOk()->assertJson(['success' => true]);
    ($this->callback)($payment)->assertOk();

    $receipt = BillingReceipt::firstOrFail();

    expect(BillingReceipt::count())->toBe(1)
        ->and($receipt->amount)->toBe(100000)
        ->and($receipt->method)->toBe('qris')
        ->and($receipt->reference)->toBe('T0001000000000000001')
        ->and($receipt->recorded_by_name)->toBe('Tripay')
        ->and($invoice->fresh()->paid_amount)->toBe(100000)
        ->and($invoice->fresh()->status)->toBe('partial')
        ->and($payment->fresh()->status)->toBe('paid')
        ->and($payment->fresh()->open_customer_id)->toBeNull()
        ->and($payment->fresh()->receipt_id)->toBe($receipt->id)
        ->and($payment->fresh()->fee_customer)->toBe(750);
});

test('fee pelanggan tidak masuk ledger dan tidak mengurangi invoice', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(150000);

    ($this->callback)($payment)->assertOk();

    expect($invoice->fresh()->status)->toBe('paid')
        ->and(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(0)
        ->and(BillingReceipt::firstOrFail()->amount)->toBe(150000);
});

test('titip saldo dari gateway masuk saldo pelanggan', function () {
    ($this->fakeTripay)();
    $payment = ($this->createPayment)(60000, 'QRIS2', 'deposit');

    ($this->callback)($payment)->assertOk();

    expect(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(60000);
});

test('callback dengan signature salah ditolak dan tidak mengkredit', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, [], 'salah')->assertStatus(401);

    expect(BillingReceipt::count())->toBe(0)
        ->and($invoice->fresh()->paid_amount)->toBe(0)
        ->and($payment->fresh()->status)->toBe('pending');
});

test('callback merchant ref tidak dikenal dijawab 404', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, ['merchant_ref' => 'MB-TIDAKADA'])->assertStatus(404);

    expect(BillingReceipt::count())->toBe(0);
});

test('nominal callback kurang dari nominal tersimpan tidak dikredit', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, ['total_amount' => 50000])->assertStatus(422);

    expect(BillingReceipt::count())->toBe(0)
        ->and($payment->fresh()->status)->toBe('pending');
});

test('callback EXPIRED menutup upaya dan pelanggan boleh membuat upaya baru', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, ['status' => 'EXPIRED'])->assertOk();

    expect($payment->fresh()->status)->toBe('expired')
        ->and($payment->fresh()->open_customer_id)->toBeNull();

    ($this->fakeTripay)();

    expect(($this->createPayment)()->status)->toBe('pending');
});

test('PAID yang datang setelah EXPIRED tetap dikredit karena uang sudah masuk', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, ['status' => 'EXPIRED'])->assertOk();
    ($this->callback)($payment)->assertOk();

    expect($invoice->fresh()->paid_amount)->toBe(100000)
        ->and($payment->fresh()->status)->toBe('paid');
});

test('PAID setelah invoice lunas lewat jalur lain menjadi saldo titip', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(100000);

    DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'void']);

    ($this->callback)($payment)->assertOk();

    expect(BillingReceipt::count())->toBe(1)
        ->and(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(100000);
});

test('REFUND setelah dikredit menandai pembayaran tanpa membatalkan receipt', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment)->assertOk();
    ($this->callback)($payment, ['status' => 'REFUND'])->assertOk();

    expect($payment->fresh()->status)->toBe('refund_flagged')
        ->and(BillingReceipt::firstOrFail()->status)->toBe('active');
});

test('callback open payment diabaikan', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);

    ($this->callback)($payment, ['is_closed_payment' => 0])->assertOk();

    expect(BillingReceipt::count())->toBe(0)
        ->and($payment->fresh()->status)->toBe('pending');
});

test('rekonsiliasi mengkredit pembayaran yang callback-nya hilang', function () {
    ($this->fakeTripay)();
    $invoice = $this->ledgerInvoice($this->ledgerCustomer, 150000);
    $payment = ($this->createPayment)(100000);
    $payment->forceFill(['created_at' => now()->subMinutes(30)])->save();

    Http::fake([
        '*/transaction/detail*' => Http::response([
            'success' => true,
            'data' => [
                'reference' => 'T0001000000000000001',
                'status' => 'PAID',
                'amount' => 100000,
                'fee_customer' => 750,
                'paid_at' => time(),
            ],
        ]),
    ]);

    expect(app(TripayPayments::class)->reconcile())->toBe(1);

    expect($invoice->fresh()->paid_amount)->toBe(100000)
        ->and($payment->fresh()->status)->toBe('paid');
});

test('rekonsiliasi menutup upaya yang sudah lewat batas dan belum dibayar', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->ledgerCustomer);
    $payment = ($this->createPayment)(100000);
    $payment->forceFill([
        'created_at' => now()->subHours(2),
        'expired_at' => now()->subHour(),
    ])->save();

    Http::fake([
        '*/transaction/detail*' => Http::response([
            'success' => true,
            'data' => ['reference' => 'T0001000000000000001', 'status' => 'UNPAID'],
        ]),
    ]);

    app(TripayPayments::class)->reconcile();

    expect($payment->fresh()->status)->toBe('expired')
        ->and($payment->fresh()->open_customer_id)->toBeNull()
        ->and(BillingReceipt::count())->toBe(0);
});

test('endpoint webhook tidak memakai sesi atau CSRF', function () {
    $route = app('router')->getRoutes()->getByName('webhooks.tripay');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->not->toContain('web')
        ->and($route->gatherMiddleware())->not->toContain(IdleLock::class);
});
