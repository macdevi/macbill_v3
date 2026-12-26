<?php

use App\Models\User;
use App\Services\OfferedPackages;
use Illuminate\Support\Facades\DB;

test('paket yang ditawarkan hanya yang dipilih untuk router pelanggan dan lolos aturan', function () {
    $r1 = paketRouter('R1');
    $r2 = paketRouter('R2');

    $sekarang = paketBuat('Sekarang', 100000, 'pppoe', true, [$r1 => 'p-now']);
    $naik = paketBuat('Naik', 200000, 'pppoe', true, [$r1 => 'p-up']);
    $routerLain = paketBuat('Router lain', 250000, 'pppoe', true, [$r2 => 'p-r2']);
    $nonaktif = paketBuat('Nonaktif', 300000, 'pppoe', false, [$r1 => 'p-off']);
    $belumDipetakan = paketBuat('Belum dipetakan', 350000);
    paketBuat('Tidak dipilih', 400000, 'pppoe', true, [$r1 => 'p-nc']);
    $statis = paketBuat('Statis', 150000, 'static');

    foreach ([$sekarang, $naik, $routerLain, $nonaktif, $belumDipetakan, $statis] as $id) {
        paketTawarkan($id, $r1);
    }

    $pelanggan = paketPelanggan($r1, $sekarang);

    expect(OfferedPackages::forCustomer($pelanggan)->pluck('name')->all())->toBe(['Naik']);
});

test('pelanggan IP statis hanya melihat paket statis yang dipilih', function () {
    $router = paketRouter();
    $statisA = paketBuat('Statis A', 100000, 'static');
    $statisB = paketBuat('Statis B', 150000, 'static');
    $pppoe = paketBuat('PPPoE', 120000, 'pppoe', true, [$router => 'p']);

    foreach ([$statisB, $pppoe] as $id) {
        paketTawarkan($id, $router);
    }

    $pelanggan = paketPelanggan($router, $statisA, 'static');

    expect(OfferedPackages::forCustomer($pelanggan)->pluck('name')->all())->toBe(['Statis B']);
});

test('superadmin menyimpan paket pilihan per router dan server menyaring yang tidak layak', function () {
    $r1 = paketRouter('R1');
    $r2 = paketRouter('R2');
    $layak = paketBuat('Layak', 100000, 'pppoe', true, [$r1 => 'p-ok']);
    $nonaktif = paketBuat('Nonaktif', 100000, 'pppoe', false, [$r1 => 'p-off']);
    $belumDipetakan = paketBuat('Belum dipetakan', 100000);
    $statis = paketBuat('Statis', 100000, 'static');

    $this->actingAs(paketAdmin())
        ->put(route('packages.offered'), [
            'offers' => [
                $r1 => [$layak, $nonaktif, $belumDipetakan, $statis],
                $r2 => [$layak, $statis],
            ],
        ])
        ->assertRedirect(route('packages.index'));

    $untuk = fn (int $routerId) => DB::table('package_offers')
        ->where('network_router_id', $routerId)
        ->pluck('internet_package_id')
        ->map(fn ($id) => (int) $id)
        ->sort()
        ->values()
        ->all();

    expect($untuk($r1))->toBe([$layak, $statis])
        ->and($untuk($r2))->toBe([$statis]);

    $this->actingAs(paketAdmin())
        ->put(route('packages.offered'), [])
        ->assertRedirect(route('packages.index'));

    expect(DB::table('package_offers')->count())->toBe(0);
});

test('akun admin nonaktif tidak dapat mengubah paket pilihan', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => false]))
        ->put(route('packages.offered'), [])
        ->assertForbidden();
});

test('admin aktif dapat mengubah paket pilihan', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->put(route('packages.offered'), [])
        ->assertSessionHasNoErrors()
        ->assertRedirect();
});
