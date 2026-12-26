<?php

use App\Models\CustomerRequest;
use Illuminate\Support\Facades\DB;

test('halaman Paket menampilkan paket yang ditawarkan dengan tag upgrade', function () {
    [$pelanggan] = paketSkenarioPortal();

    $this->withSession(paketSesiPortal($pelanggan))
        ->get(route('portal.packages'))
        ->assertOk()
        ->assertSee('Naik')
        ->assertSee('Upgrade')
        ->assertDontSee('Tidak ditawarkan');
});

test('pelanggan mengajukan paket yang ditawarkan', function () {
    [$pelanggan, $naik] = paketSkenarioPortal();

    $this->withSession(paketSesiPortal($pelanggan))
        ->post(route('portal.packages.store'), ['package_id' => $naik])
        ->assertRedirect(route('portal.packages'));

    $this->assertDatabaseHas('customer_requests', [
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'pending',
        'current_package_id' => $pelanggan->internet_package_id,
        'requested_package_id' => $naik,
    ]);
});

test('paket yang tidak ditawarkan ditolak', function () {
    [$pelanggan, , $lain] = paketSkenarioPortal();

    $this->withSession(paketSesiPortal($pelanggan))
        ->post(route('portal.packages.store'), ['package_id' => $lain])
        ->assertSessionHasErrors('package_id');

    $this->assertDatabaseCount('customer_requests', 0);
});

test('hanya satu permintaan perubahan paket aktif per pelanggan', function () {
    [$pelanggan, $naik] = paketSkenarioPortal();
    $sesi = paketSesiPortal($pelanggan);

    $this->withSession($sesi)->post(route('portal.packages.store'), ['package_id' => $naik]);
    $this->withSession($sesi)
        ->post(route('portal.packages.store'), ['package_id' => $naik])
        ->assertSessionHasErrors('package_id');

    $this->assertDatabaseCount('customer_requests', 1);
});

test('pelanggan membatalkan permintaannya sendiri tetapi tidak milik orang lain', function () {
    [$pelanggan, $naik] = paketSkenarioPortal();
    $lain = paketPelanggan((int) $pelanggan->network_router_id, (int) $pelanggan->internet_package_id);

    $milikLain = CustomerRequest::create([
        'customer_id' => $lain->id,
        'type' => 'package_change',
        'status' => 'pending',
        'current_package_id' => $lain->internet_package_id,
        'requested_package_id' => $naik,
    ]);
    $milikSendiri = CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'pending',
        'current_package_id' => $pelanggan->internet_package_id,
        'requested_package_id' => $naik,
    ]);

    $sesi = paketSesiPortal($pelanggan);

    $this->withSession($sesi)->post(route('portal.packages.cancel', $milikLain->id));
    $this->withSession($sesi)->post(route('portal.packages.cancel', $milikSendiri->id));

    expect($milikLain->fresh()->status)->toBe('pending')
        ->and($milikSendiri->fresh()->status)->toBe('cancelled');
});

test('keluhan divalidasi dan dibatasi tiga yang menunggu', function () {
    [$pelanggan] = paketSkenarioPortal();
    $sesi = paketSesiPortal($pelanggan);

    $this->withSession($sesi)
        ->post(route('portal.requests.store'), ['type' => 'complaint', 'message' => 'pendek'])
        ->assertSessionHasErrors('message');

    foreach (range(1, 3) as $nomor) {
        $this->withSession($sesi)
            ->post(route('portal.requests.store'), [
                'type' => 'billing',
                'message' => 'Tagihan saya bermasalah nomor '.$nomor,
            ])
            ->assertRedirect(route('portal.help'));
    }

    $this->withSession($sesi)
        ->post(route('portal.requests.store'), [
            'type' => 'complaint',
            'message' => 'Keluhan keempat yang cukup panjang',
        ])
        ->assertSessionHasErrors('message');

    expect(DB::table('customer_requests')->count())->toBe(3);
});
