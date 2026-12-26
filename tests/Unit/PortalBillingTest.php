<?php

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\TripayPayment;
use App\Models\Wilayah;
use App\Services\BillingLedger;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function portalPayCustomer($test, ?string $name = null): Customer
{
    $customer = $test->ledgerCustomer();

    DB::table('customers')->where('id', $customer->id)->update([
        'pppoe_password' => Crypt::encryptString('rahasia-123'),
        'service_status' => 'active',
        'name' => $name ?? 'Pelanggan contoh pengujian',
    ]);

    return Customer::findOrFail($customer->id);
}

function portalPaySession(Customer $customer): array
{
    return ['portal_customer_id' => $customer->id, 'portal_last_activity' => time()];
}

function portalPayReceipt(Customer $customer, int $amount): BillingReceipt
{
    return app(BillingLedger::class)->receiveGateway($customer->id, [
        'request_key' => (string) Str::uuid(),
        'amount' => $amount,
        'paid_on' => now('Asia/Jakarta')->format('Y-m-d'),
        'method' => 'qris',
        'reference' => 'T-'.Str::upper(Str::random(8)),
    ]);
}

beforeEach(function () {
    config()->set('payments.gateway', 'tripay');
    config()->set('tripay.mode', 'sandbox');
    config()->set('tripay.merchant_code', 'T1234');
    config()->set('tripay.api_key', 'api-key');
    config()->set('tripay.private_key', 'priv-key');

    $this->customer = portalPayCustomer($this);

    $this->fakeTripay = function () {
        $n = 0;

        Http::fake([
            '*/transaction/create' => function () use (&$n) {
                $n++;
                $reference = 'T000100000000000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);

                return Http::response([
                    'success' => true,
                    'data' => [
                        'reference' => $reference,
                        'fee_customer' => 750,
                        'pay_code' => $n === 2 ? 'ALFA123456' : null,
                        'qr_url' => $n === 2 ? null : 'https://tripay.co.id/qr/'.$n,
                        'checkout_url' => 'https://tripay.co.id/checkout/'.$reference,
                    ],
                ]);
            },
        ]);
    };

    $this->as = fn (?Customer $c = null) => $this->withSession(portalPaySession($c ?? $this->customer));
});

test('halaman portal baru mengarahkan tamu ke login', function () {
    foreach (['portal.invoices', 'portal.history', 'portal.pay'] as $name) {
        $this->get(route($name))->assertRedirect(route('login'));
    }

    $this->get(route('portal.receipts.show', 1))->assertRedirect(route('login'));
    $this->get(route('portal.payments.show', 1))->assertRedirect(route('login'));
    $this->post(route('portal.pay.store'), [])->assertRedirect(route('login'));
});

test('daftar tagihan hanya menampilkan invoice milik pelanggan', function () {
    $own = $this->ledgerInvoice($this->customer, 150000);
    $other = $this->ledgerInvoice(portalPayCustomer($this, 'Pelanggan Lain'), 777000);

    ($this->as)()->get(route('portal.invoices'))
        ->assertOk()
        ->assertSee($own->number)
        ->assertDontSee($other->number)
        ->assertDontSee('Rp777.000');
});

test('invoice dibatalkan tidak tampil di portal', function () {
    $invoice = $this->ledgerInvoice($this->customer, 150000);
    DB::table('invoices')->where('id', $invoice->id)->update(['status' => 'void']);

    ($this->as)()->get(route('portal.invoices'))
        ->assertOk()
        ->assertDontSee($invoice->number);
});

test('riwayat hanya menampilkan penerimaan milik pelanggan', function () {
    $this->ledgerInvoice($this->customer, 150000);
    $mine = portalPayReceipt($this->customer, 50000);

    $otherCustomer = portalPayCustomer($this, 'Pelanggan Lain');
    $this->ledgerInvoice($otherCustomer, 150000);
    $theirs = portalPayReceipt($otherCustomer, 66000);

    ($this->as)()->get(route('portal.history'))
        ->assertOk()
        ->assertSee('NOTA-'.str_pad((string) $mine->id, 8, '0', STR_PAD_LEFT))
        ->assertDontSee('NOTA-'.str_pad((string) $theirs->id, 8, '0', STR_PAD_LEFT))
        ->assertDontSee('Rp66.000');
});

test('nota milik pelanggan lain tidak bisa dibuka', function () {
    $otherCustomer = portalPayCustomer($this, 'Pelanggan Lain');
    $this->ledgerInvoice($otherCustomer, 150000);
    $theirs = portalPayReceipt($otherCustomer, 66000);

    ($this->as)()->get(route('portal.receipts.show', $theirs->id))->assertNotFound();
});

test('nota sendiri tampil dan tombol bukti memakai nomor WA wilayah', function () {
    $this->ledgerInvoice($this->customer, 150000);
    $receipt = portalPayReceipt($this->customer, 50000);

    ($this->as)()->get(route('portal.receipts.show', $receipt->id))
        ->assertOk()
        ->assertSee('NOTA PEMBAYARAN')
        ->assertDontSee('Kirim bukti ke admin wilayah');

    $area = Wilayah::create(['name' => 'Wilayah Uji', 'code' => 'UJI', 'admin_whatsapp' => '6281234567890']);
    DB::table('customers')->where('id', $this->customer->id)->update(['wilayah_id' => $area->id]);

    ($this->as)(Customer::findOrFail($this->customer->id))
        ->get(route('portal.receipts.show', $receipt->id))
        ->assertOk()
        ->assertSee('Kirim bukti ke admin wilayah')
        ->assertSee('https://wa.me/6281234567890?text=', false);
});

test('form bayar menampilkan sisa tagihan dan metode pembayaran', function () {
    $this->ledgerInvoice($this->customer, 150000);

    ($this->as)()->get(route('portal.pay'))
        ->assertOk()
        ->assertSee('Rp150.000')
        ->assertSee('QRIS')
        ->assertSee('Alfamart')
        ->assertSee('Indomaret');
});

test('pelanggan membuat pembayaran QRIS dan diarahkan ke halamannya', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->customer, 150000);

    $response = ($this->as)()->post(route('portal.pay.store'), [
        'amount' => 'Rp 100.000',
        'channel' => 'QRIS2',
    ]);

    $payment = TripayPayment::firstOrFail();

    $response->assertRedirect(route('portal.payments.show', $payment->id));

    expect($payment->customer_id)->toBe($this->customer->id)
        ->and($payment->amount)->toBe(100000)
        ->and($payment->kind)->toBe('payment');

    ($this->as)()->get(route('portal.payments.show', $payment->id))
        ->assertOk()
        ->assertSee('Menunggu pembayaran')
        ->assertSee('Rp100.750')
        ->assertSee('https://tripay.co.id/qr/1', false);
});

test('pembayaran minimarket menampilkan kode bayar', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->customer, 150000);

    // permintaan pertama dipakai agar penghitung respons palsu mencapai 2
    ($this->as)()->post(route('portal.pay.store'), ['amount' => '50000', 'channel' => 'QRIS2']);
    TripayPayment::query()->update(['status' => 'expired', 'open_customer_id' => null]);

    ($this->as)()->post(route('portal.pay.store'), ['amount' => '60000', 'channel' => 'ALFAMART']);

    $payment = TripayPayment::where('method_code', 'ALFAMART')->firstOrFail();

    ($this->as)()->get(route('portal.payments.show', $payment->id))
        ->assertOk()
        ->assertSee('ALFA123456');
});

test('nominal melebihi sisa tagihan diterima dan tetap berjenis payment', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->customer, 150000);

    ($this->as)()->post(route('portal.pay.store'), [
        'amount' => '200000',
        'channel' => 'QRIS2',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $payment = TripayPayment::firstOrFail();

    expect($payment->kind)->toBe('payment')
        ->and($payment->amount)->toBe(200000);
});

test('jenis pembayaran ditentukan server, bukan kiriman pengguna', function () {
    ($this->fakeTripay)();
    $this->ledgerInvoice($this->customer, 150000);

    ($this->as)()->post(route('portal.pay.store'), [
        'kind' => 'deposit',
        'amount' => '50000',
        'channel' => 'QRIS2',
    ])->assertRedirect();

    expect(TripayPayment::firstOrFail()->kind)->toBe('payment');
});

test('form bayar tidak menampilkan pilihan jenis pembayaran', function () {
    $this->ledgerInvoice($this->customer, 150000);

    ($this->as)()->get(route('portal.pay'))
        ->assertOk()
        ->assertDontSee('Jenis pembayaran')
        ->assertDontSee('Titip saldo (dipakai');
});

test('titip saldo dari portal tanpa invoice', function () {
    ($this->fakeTripay)();

    ($this->as)()->post(route('portal.pay.store'), [
        'amount' => '50000',
        'channel' => 'QRIS2',
    ])->assertRedirect();

    expect(TripayPayment::firstOrFail()->kind)->toBe('deposit');
});

test('metode pembayaran di luar daftar ditolak', function () {
    Http::fake();
    $this->ledgerInvoice($this->customer, 150000);

    ($this->as)()->post(route('portal.pay.store'), [
        'amount' => '50000',
        'channel' => 'BCAVA',
    ])->assertSessionHasErrors('channel');

    Http::assertNothingSent();
});

test('halaman pembayaran milik pelanggan lain tidak bisa dibuka', function () {
    $otherCustomer = portalPayCustomer($this, 'Pelanggan Lain');
    $theirs = TripayPayment::create([
        'request_uuid' => (string) Str::uuid(),
        'customer_id' => $otherCustomer->id,
        'open_customer_id' => $otherCustomer->id,
        'kind' => 'payment',
        'amount' => 100000,
        'fee_customer' => 750,
        'total_amount' => 100750,
        'method_code' => 'QRIS2',
        'merchant_ref' => 'MB-ORANGLAIN',
        'status' => 'pending',
    ]);

    ($this->as)()->get(route('portal.payments.show', $theirs->id))->assertNotFound();
});

test('pembayaran yang sudah diterima menampilkan nota dan tombol bukti', function () {
    $this->ledgerInvoice($this->customer, 150000);
    $receipt = portalPayReceipt($this->customer, 50000);

    $area = Wilayah::create(['name' => 'Wilayah Uji', 'code' => 'UJI', 'admin_whatsapp' => '6281234567890']);
    DB::table('customers')->where('id', $this->customer->id)->update(['wilayah_id' => $area->id]);

    $payment = TripayPayment::create([
        'request_uuid' => (string) Str::uuid(),
        'customer_id' => $this->customer->id,
        'kind' => 'payment',
        'amount' => 50000,
        'fee_customer' => 750,
        'total_amount' => 50750,
        'method_code' => 'QRIS2',
        'merchant_ref' => 'MB-LUNAS',
        'status' => 'paid',
        'receipt_id' => $receipt->id,
    ]);

    ($this->as)(Customer::findOrFail($this->customer->id))
        ->get(route('portal.payments.show', $payment->id))
        ->assertOk()
        ->assertSee('Pembayaran diterima')
        ->assertSee('Lihat nota')
        ->assertSee('Kirim bukti ke admin wilayah');
});

test('pelanggan yang layanannya dihentikan tidak bisa membuat pembayaran', function () {
    Http::fake();
    $this->ledgerInvoice($this->customer, 150000);
    DB::table('customers')->where('id', $this->customer->id)->update(['service_status' => 'stopped']);

    ($this->as)()->post(route('portal.pay.store'), [
        'amount' => '50000',
        'channel' => 'QRIS2',
    ])->assertRedirect(route('login'));

    expect(TripayPayment::count())->toBe(0);
    Http::assertNothingSent();
});
