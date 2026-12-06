<?php

use App\Models\Olt;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['wilayah.enforce' => true]);
});

function aksesOlt(string $name): Olt
{
    return Olt::query()->create([
        'name' => $name,
        'vendor' => 'cdata',
        'host' => '192.0.2.50',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

test('admin hanya melihat OLT yang diberi akses', function () {
    $alfa = aksesOlt('OLT Alfa');
    aksesOlt('OLT Beta');

    $admin = User::factory()->create();
    $admin->olts()->attach($alfa->id);

    $this->actingAs($admin)
        ->get('/olts')
        ->assertOk()
        ->assertSee('OLT Alfa')
        ->assertDontSee('OLT Beta');
});

test('admin tidak dapat membuka OLT di luar akses', function () {
    $alfa = aksesOlt('OLT Alfa');
    $beta = aksesOlt('OLT Beta');

    $admin = User::factory()->create();
    $admin->olts()->attach($alfa->id);

    $this->actingAs($admin)
        ->post('/olts/'.$beta->id.'/status')
        ->assertNotFound();
});

test('super admin melihat semua OLT', function () {
    aksesOlt('OLT Alfa');
    aksesOlt('OLT Beta');

    $super = User::factory()->create(['role' => 'super_admin']);

    $this->actingAs($super)
        ->get('/olts')
        ->assertOk()
        ->assertSee('OLT Alfa')
        ->assertSee('OLT Beta');
});

test('saklar wilayah mati tidak membatasi OLT', function () {
    config(['wilayah.enforce' => false]);

    aksesOlt('OLT Alfa');
    aksesOlt('OLT Beta');

    $this->actingAs(User::factory()->create())
        ->get('/olts')
        ->assertOk()
        ->assertSee('OLT Alfa')
        ->assertSee('OLT Beta');
});

test('super admin memberi akses OLT ke admin lewat halaman pengguna', function () {
    $olt = aksesOlt('OLT Alfa');
    $wilayahId = DB::table('wilayah')->insertGetId([
        'name' => 'Wilayah Uji',
        'code' => 'UJI',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $super = User::factory()->create(['role' => 'super_admin']);
    $admin = User::factory()->create();

    $this->actingAs($super)
        ->put(route('users.update', $admin), [
            'name' => 'Admin Uji',
            'username' => 'admin-uji',
            'email' => $admin->email,
            'role' => 'admin',
            'wilayah_ids' => [$wilayahId],
            'olt_ids' => [$olt->id],
        ])
        ->assertRedirect(route('users.index'));

    expect($admin->olts()->count())->toBe(1)
        ->and($admin->olts()->first()->id)->toBe($olt->id);
});
