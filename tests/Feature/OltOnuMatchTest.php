<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;

function oltUntukPencocokan(string $vendor = 'hsgq'): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Cocok',
        'vendor' => $vendor,
        'host' => '192.0.2.30',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

function superAdminUntukPencocokan(): User
{
    return User::factory()->create(['role' => 'super_admin']);
}

test('tamu diarahkan ke halaman masuk', function () {
    $olt = oltUntukPencocokan();

    $this->get('/olts/'.$olt->id.'/onus/pppoe')->assertRedirect(route('login'));
});

test('pencocokan ditolak untuk OLT yang belum punya pembaca ONU', function () {
    $olt = oltUntukPencocokan('jolink');

    $this->actingAs(superAdminUntukPencocokan())
        ->get('/olts/'.$olt->id.'/onus/pppoe')
        ->assertNotFound();
});

test('pencocokan tersedia untuk OLT C-Data', function () {
    $olt = oltUntukPencocokan('cdata');

    OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => 21495809,
        'pon_port' => 1,
        'onu_number' => 1,
        'name' => 'T.Rudy',
        'mac' => '1c:25:e1:5b:83:2a',
        'status_code' => 1,
        'rx_power' => -16.7,
        'synced_at' => now(),
    ]);

    $this->actingAs(superAdminUntukPencocokan())
        ->get('/olts/'.$olt->id.'/onus/pppoe')
        ->assertOk()
        ->assertSee('T.Rudy');
});

test('admin biasa tidak boleh membuka pratinjau pencocokan walau punya akses OLT', function () {
    $olt = oltUntukPencocokan();
    $admin = User::factory()->create(['role' => 'admin']);
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)
        ->get('/olts/'.$olt->id.'/onus/pppoe')
        ->assertForbidden();
});

test('halaman pencocokan memberi tahu bila belum ada router', function () {
    $olt = oltUntukPencocokan();

    OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => 1,
        'pon_port' => 1,
        'onu_number' => 1,
        'name' => 'Contoh ONU',
        'mac' => 'aa:bb:cc:dd:ee:70',
        'status_code' => 1,
        'rx_power' => -20.5,
        'synced_at' => now(),
    ]);

    $this->actingAs(superAdminUntukPencocokan())
        ->get('/olts/'.$olt->id.'/onus/pppoe')
        ->assertOk()
        ->assertSee('Belum ada router MikroTik terdaftar')
        ->assertSee('Contoh ONU')
        ->assertSee('Tidak ada sesi');
});
