<?php

use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Services\CustomerPackageChange;
use App\Services\CustomerPackageSwitch;
use App\Services\InvoicePeriod;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

function paketCustomerSegar(int $id): Customer
{
    return Customer::withoutGlobalScopes()->findOrFail($id);
}

test('profil berbeda: router diganti lalu paket pelanggan berubah', function () {
    [$pelanggan, $permintaan, , $baru] = paketSkenarioJadwal();
    $gateway = paketGatewayPalsu('ok');
    $switch = new CustomerPackageSwitch($gateway, paketPembacaPalsu('p-lama'));

    expect($switch->apply($permintaan->id))->toBe('done')
        ->and($gateway->calls)->toBe(1)
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($baru)
        ->and($permintaan->fresh()->status)->toBe('done');

    $this->assertDatabaseHas('customer_network_actions', [
        'customer_id' => $pelanggan->id,
        'kind' => 'package_change',
        'status' => 'succeeded',
        'open_customer_id' => null,
    ]);
});

test('profil normal sama: hanya billing berubah dan router tidak disentuh', function () {
    [$pelanggan, $permintaan, , $baru] = paketSkenarioJadwal('p-sama', 'p-sama');
    $gateway = paketGatewayPalsu('before');
    $switch = new CustomerPackageSwitch($gateway, paketPembacaPalsu('p-sama'));

    expect($switch->apply($permintaan->id))->toBe('done')
        ->and($gateway->calls)->toBe(0)
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($baru);
});

test('router gagal sebelum menulis: paket tetap dan jadwal tetap menunggu', function () {
    [$pelanggan, $permintaan, $lama] = paketSkenarioJadwal();
    $switch = new CustomerPackageSwitch(paketGatewayPalsu('before'), paketPembacaPalsu('p-lama'));

    expect($switch->apply($permintaan->id))->toBe('failed')
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($lama)
        ->and($permintaan->fresh()->status)->toBe('approved');

    $this->assertDatabaseHas('customer_network_actions', [
        'customer_id' => $pelanggan->id,
        'status' => 'rejected',
        'open_customer_id' => null,
    ]);
});

test('profil akun di router tidak dikenali: penerapan ditunda tanpa menulis', function () {
    [$pelanggan, $permintaan, $lama] = paketSkenarioJadwal();
    $gateway = paketGatewayPalsu('ok');
    $switch = new CustomerPackageSwitch($gateway, paketPembacaPalsu('p-asing'));

    expect($switch->apply($permintaan->id))->toBe('failed')
        ->and($gateway->calls)->toBe(0)
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($lama);
});

test('hasil tidak pasti mengunci pelanggan lalu direkonsiliasi ke paket baru', function () {
    [$pelanggan, $permintaan, $lama, $baru] = paketSkenarioJadwal();
    $switch = new CustomerPackageSwitch(paketGatewayPalsu('after'), paketPembacaPalsu('p-lama'));

    expect($switch->apply($permintaan->id))->toBe('uncertain')
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($lama);

    $this->assertDatabaseHas('customer_network_actions', [
        'customer_id' => $pelanggan->id,
        'status' => 'uncertain',
        'open_customer_id' => $pelanggan->id,
    ]);

    expect($switch->apply($permintaan->id))->toBe('failed');

    $diperiksa = new CustomerPackageSwitch(paketGatewayPalsu('ok'), paketPembacaPalsu('p-baru'));

    expect($diperiksa->reconcile())->toBe(['applied' => 1, 'released' => 0, 'unknown' => 0])
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($baru)
        ->and($permintaan->fresh()->status)->toBe('done');

    $this->assertDatabaseHas('customer_network_actions', [
        'customer_id' => $pelanggan->id,
        'status' => 'succeeded',
        'open_customer_id' => null,
    ]);
});

test('rekonsiliasi melepas kunci bila router belum berubah', function () {
    [$pelanggan, $permintaan, $lama] = paketSkenarioJadwal();
    $switch = new CustomerPackageSwitch(paketGatewayPalsu('after'), paketPembacaPalsu('p-lama'));
    $switch->apply($permintaan->id);

    expect($switch->reconcile())->toBe(['applied' => 0, 'released' => 1, 'unknown' => 0])
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($lama)
        ->and($permintaan->fresh()->status)->toBe('approved');

    $this->assertDatabaseHas('customer_network_actions', [
        'customer_id' => $pelanggan->id,
        'status' => 'rejected',
        'open_customer_id' => null,
    ]);
});

test('permintaan dibatalkan bila paket pelanggan sudah berubah sebelum jadwal', function () {
    [$pelanggan, $permintaan] = paketSkenarioJadwal();
    $lain = paketBuat('Paket Lain', 300000, 'pppoe', true, [(int) $pelanggan->network_router_id => 'p-lain']);

    DB::table('customers')->where('id', $pelanggan->id)->update(['internet_package_id' => $lain]);

    $switch = new CustomerPackageSwitch(paketGatewayPalsu('ok'), paketPembacaPalsu('p-lain'));

    expect($switch->apply($permintaan->id))->toBe('cancelled')
        ->and($permintaan->fresh()->status)->toBe('cancelled');
});

test('pelanggan IP statis: hanya billing yang berubah', function () {
    $router = paketRouter();
    $lama = paketBuat('Statis Lama', 100000, 'static');
    $baru = paketBuat('Statis Baru', 150000, 'static');
    $pelanggan = paketPelanggan($router, $lama, 'static');

    $permintaan = CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'approved',
        'current_package_id' => $lama,
        'requested_package_id' => $baru,
        'effective_from' => InvoicePeriod::today()->subDay()->toDateString(),
    ]);

    $gateway = paketGatewayPalsu('before');
    $switch = new CustomerPackageSwitch($gateway, paketPembacaPalsu('apa-saja'));

    expect($switch->apply($permintaan->id))->toBe('done')
        ->and($gateway->calls)->toBe(0)
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($baru);
});

test('perintah terjadwal hanya menerapkan permintaan yang sudah jatuh tempo', function () {
    [$pelanggan, $permintaan, , $baru] = paketSkenarioJadwal();

    $permintaan->update(['effective_from' => InvoicePeriod::today()->addDay()->toDateString()]);

    $this->app->instance(
        CustomerPackageSwitch::class,
        new CustomerPackageSwitch(paketGatewayPalsu('ok'), paketPembacaPalsu('p-lama'))
    );

    $this->artisan('billing:apply-package-changes')->assertSuccessful();

    expect($permintaan->fresh()->status)->toBe('approved');

    $permintaan->update(['effective_from' => InvoicePeriod::today()->toDateString()]);

    $this->artisan('billing:apply-package-changes')->assertSuccessful();

    expect($permintaan->fresh()->status)->toBe('done')
        ->and((int) paketCustomerSegar($pelanggan->id)->internet_package_id)->toBe($baru);
});

test('tanggal berlaku default adalah tanggal terbit berikutnya', function (string $sekarang, int $hari, string $diharapkan) {
    $waktu = CarbonImmutable::parse($sekarang.' 12:00:00', InvoicePeriod::TZ);
    Carbon::setTestNow($waktu);
    CarbonImmutable::setTestNow($waktu);

    try {
        $pelanggan = new Customer;
        $pelanggan->invoice_day = $hari;

        expect(CustomerPackageChange::nextEffectiveDate($pelanggan)?->toDateString())->toBe($diharapkan);
    } finally {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }
})->with([
    'sebelum tanggal terbit' => ['2026-12-10', 15, '2026-12-15'],
    'tepat pada tanggal terbit' => ['2026-12-15', 15, '2027-01-15'],
    'setelah tanggal terbit' => ['2026-12-20', 15, '2027-01-15'],
    'tanggal 31 pada bulan pendek' => ['2027-01-31', 31, '2027-02-28'],
    'awal bulan pendek' => ['2027-02-01', 31, '2027-02-28'],
]);
