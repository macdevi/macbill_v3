<?php

use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Support\Facades\DB;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function wilayahSuperAdmin(): User
{
    $user = User::factory()->createQuietly();
    DB::table('users')->where('id', $user->id)->update(['role' => 'super_admin']);

    return $user->fresh();
}

test('nomor WhatsApp admin wilayah disimpan dalam format internasional', function () {
    $this->actingAs(wilayahSuperAdmin())
        ->post(route('wilayah.store'), [
            'name' => 'Wilayah Uji',
            'code' => 'UJI',
            'admin_whatsapp' => '0812-3456-7890',
        ])
        ->assertRedirect(route('wilayah.index'));

    expect(Wilayah::where('code', 'UJI')->value('admin_whatsapp'))->toBe('6281234567890');
});

test('nomor WhatsApp admin boleh dikosongkan', function () {
    $this->actingAs(wilayahSuperAdmin())
        ->post(route('wilayah.store'), [
            'name' => 'Wilayah Kosong',
            'code' => 'KOSONG',
            'admin_whatsapp' => '',
        ])
        ->assertRedirect(route('wilayah.index'));

    expect(Wilayah::where('code', 'KOSONG')->value('admin_whatsapp'))->toBeNull();
});

test('nomor WhatsApp admin yang tidak valid ditolak', function () {
    $this->actingAs(wilayahSuperAdmin())
        ->post(route('wilayah.store'), [
            'name' => 'Wilayah Salah',
            'code' => 'SALAH',
            'admin_whatsapp' => 'abc',
        ])
        ->assertSessionHasErrors('admin_whatsapp');

    expect(Wilayah::where('code', 'SALAH')->exists())->toBeFalse();
});

test('nomor WhatsApp admin dapat diubah dan dihapus lewat update', function () {
    $user = wilayahSuperAdmin();
    $area = Wilayah::create(['name' => 'Wilayah Ubah', 'code' => 'UBAH', 'admin_whatsapp' => '6281111111111']);

    $this->actingAs($user)
        ->put(route('wilayah.update', $area), [
            'name' => 'Wilayah Ubah',
            'code' => 'UBAH',
            'admin_whatsapp' => '081222222222',
        ])
        ->assertRedirect(route('wilayah.index'));

    expect($area->fresh()->admin_whatsapp)->toBe('6281222222222');

    $this->actingAs($user)
        ->put(route('wilayah.update', $area), [
            'name' => 'Wilayah Ubah',
            'code' => 'UBAH',
            'admin_whatsapp' => '',
        ])
        ->assertRedirect(route('wilayah.index'));

    expect($area->fresh()->admin_whatsapp)->toBeNull();
});

test('admin biasa tidak boleh mengubah nomor WhatsApp wilayah', function () {
    $admin = User::factory()->createQuietly();
    DB::table('users')->where('id', $admin->id)->update(['role' => 'admin']);
    $area = Wilayah::create(['name' => 'Wilayah Admin', 'code' => 'ADM', 'admin_whatsapp' => null]);

    $this->actingAs($admin->fresh())
        ->put(route('wilayah.update', $area), [
            'name' => 'Wilayah Admin',
            'code' => 'ADM',
            'admin_whatsapp' => '081333333333',
        ])
        ->assertForbidden();

    expect($area->fresh()->admin_whatsapp)->toBeNull();
});

test('halaman wilayah menampilkan nomor WhatsApp admin', function () {
    Wilayah::create(['name' => 'Wilayah Tampil', 'code' => 'TAMPIL', 'admin_whatsapp' => '6281444444444']);

    $this->actingAs(wilayahSuperAdmin())
        ->get(route('wilayah.index'))
        ->assertOk()
        ->assertSee('WhatsApp admin')
        ->assertSee('6281444444444');
});
