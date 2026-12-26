<?php

use App\Models\CustomerRequest;
use App\Services\InvoicePeriod;

function permintaanPaketUji(array $extra = []): array
{
    [$pelanggan, $naik] = paketSkenarioPortal();

    $permintaan = CustomerRequest::create(array_replace([
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'pending',
        'current_package_id' => $pelanggan->internet_package_id,
        'requested_package_id' => $naik,
    ], $extra));

    return [$pelanggan, $permintaan];
}

test('ringkasan notifikasi hanya menghitung permintaan yang menunggu', function () {
    [$pelanggan] = permintaanPaketUji();

    CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'complaint',
        'status' => 'done',
        'message' => 'Sudah selesai ditangani',
    ]);

    $this->actingAs(paketAdmin())
        ->getJson(route('notifications.summary'))
        ->assertOk()
        ->assertJsonPath('count', 1)
        ->assertJsonPath('items.0.title', 'Perubahan paket: '.$pelanggan->name);
});

test('halaman Permintaan menampilkan permintaan menunggu', function () {
    [$pelanggan] = permintaanPaketUji();

    $this->actingAs(paketAdmin())
        ->get(route('requests.index'))
        ->assertOk()
        ->assertSee($pelanggan->name)
        ->assertSee('Setujui');
});

test('admin menyetujui dengan tanggal berlaku mendatang', function () {
    [, $permintaan] = permintaanPaketUji();
    $tanggal = InvoicePeriod::today()->addDays(10)->toDateString();

    $this->actingAs(paketAdmin())
        ->post(route('requests.approve', $permintaan->id), [
            'effective_from' => $tanggal,
            'admin_note' => 'Siap diterapkan',
        ])
        ->assertSessionHasNoErrors();

    $permintaan->refresh();

    expect($permintaan->status)->toBe('approved')
        ->and($permintaan->effective_from?->toDateString())->toBe($tanggal)
        ->and($permintaan->admin_note)->toBe('Siap diterapkan');
});

test('tanggal berlaku hari ini ditolak', function () {
    [, $permintaan] = permintaanPaketUji();

    $this->actingAs(paketAdmin())
        ->post(route('requests.approve', $permintaan->id), [
            'effective_from' => InvoicePeriod::today()->toDateString(),
        ])
        ->assertSessionHasErrors('effective_from');

    expect($permintaan->fresh()->status)->toBe('pending');
});

test('persetujuan diblokir bila paket saat ini belum punya profil normal di router', function () {
    $router = paketRouter();
    $lama = paketBuat('Tanpa profil', 100000);
    $baru = paketBuat('Baru', 200000, 'pppoe', true, [$router => 'p-baru']);
    $pelanggan = paketPelanggan($router, $lama);

    $permintaan = CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'package_change',
        'status' => 'pending',
        'current_package_id' => $lama,
        'requested_package_id' => $baru,
    ]);

    $this->actingAs(paketAdmin())
        ->post(route('requests.approve', $permintaan->id), [
            'effective_from' => InvoicePeriod::today()->addDays(5)->toDateString(),
        ])
        ->assertSessionHasErrors('request');

    expect($permintaan->fresh()->status)->toBe('pending');
});

test('admin menolak permintaan dengan alasan', function () {
    [, $permintaan] = permintaanPaketUji();

    $this->actingAs(paketAdmin())
        ->post(route('requests.reject', $permintaan->id), ['admin_note' => 'Belum tersedia di wilayah Anda']);

    $permintaan->refresh();

    expect($permintaan->status)->toBe('rejected')
        ->and($permintaan->admin_note)->toBe('Belum tersedia di wilayah Anda');
});

test('admin menandai keluhan selesai dan tidak dapat menutup perubahan paket dengan cara itu', function () {
    [$pelanggan, $paket] = permintaanPaketUji();

    $keluhan = CustomerRequest::create([
        'customer_id' => $pelanggan->id,
        'type' => 'complaint',
        'status' => 'pending',
        'message' => 'Internet sering putus malam hari',
    ]);

    $admin = paketAdmin();

    $this->actingAs($admin)->post(route('requests.complete', $keluhan->id), ['admin_note' => 'Sudah dicek']);
    $this->actingAs($admin)->post(route('requests.complete', $paket->id));

    expect($keluhan->fresh()->status)->toBe('done')
        ->and($paket->fresh()->status)->toBe('pending');
});

test('admin membatalkan jadwal perubahan paket yang sudah disetujui', function () {
    [, $permintaan] = permintaanPaketUji([
        'status' => 'approved',
        'effective_from' => InvoicePeriod::today()->addDays(5)->toDateString(),
    ]);

    $this->actingAs(paketAdmin())->post(route('requests.unschedule', $permintaan->id));

    expect($permintaan->fresh()->status)->toBe('cancelled');
});
