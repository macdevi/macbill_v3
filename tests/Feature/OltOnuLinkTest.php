<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;

function oltUntukTautan(string $vendor = 'hsgq', string $host = '192.0.2.40'): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Tautan '.$host,
        'vendor' => $vendor,
        'host' => $host,
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

function onuUntukTautan(Olt $olt, ?int $customerId = null): OltOnu
{
    $onu = OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => 1,
        'pon_port' => 1,
        'onu_number' => 1,
        'name' => 'ONU Tautan',
        'mac' => 'aa:bb:cc:dd:ee:70',
        'status_code' => 1,
        'rx_power' => -20.5,
        'synced_at' => now(),
    ]);

    if ($customerId !== null) {
        $onu->forceFill(['customer_id' => $customerId])->save();
    }

    return $onu;
}

test('tamu diarahkan ke halaman masuk saat menautkan', function () {
    $olt = oltUntukTautan();

    $this->post('/olts/'.$olt->id.'/onus/pppoe/link')->assertRedirect(route('login'));
});

test('admin biasa tidak boleh menautkan walau punya akses OLT', function () {
    $olt = oltUntukTautan();
    $admin = User::factory()->create(['role' => 'admin']);
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)
        ->post('/olts/'.$olt->id.'/onus/pppoe/link')
        ->assertForbidden();
});

test('admin biasa tidak boleh melepas tautan', function () {
    $olt = oltUntukTautan();
    $onu = onuUntukTautan($olt, 999);
    $admin = User::factory()->create(['role' => 'admin']);
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)
        ->delete('/olts/'.$olt->id.'/onus/'.$onu->id.'/customer')
        ->assertForbidden();

    expect((int) $onu->fresh()->customer_id)->toBe(999);
});

test('penautan ditolak untuk OLT yang belum punya pembaca ONU', function () {
    $olt = oltUntukTautan('jolink');

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->post('/olts/'.$olt->id.'/onus/pppoe/link')
        ->assertNotFound();
});

test('penautan tanpa router memberi pesan dan tidak mengubah apa pun', function () {
    $olt = oltUntukTautan();
    $onu = onuUntukTautan($olt);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->post('/olts/'.$olt->id.'/onus/pppoe/link')
        ->assertRedirect(route('olts.onus.pppoe', ['olt' => $olt->id]))
        ->assertSessionHas('error');

    expect($onu->fresh()->customer_id)->toBeNull();
});

test('penautan tanpa router untuk OLT C-Data juga memberi pesan', function () {
    $olt = oltUntukTautan('cdata', '192.0.2.42');
    $onu = onuUntukTautan($olt);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->post('/olts/'.$olt->id.'/onus/pppoe/link')
        ->assertRedirect(route('olts.onus.pppoe', ['olt' => $olt->id]))
        ->assertSessionHas('error');

    expect($onu->fresh()->customer_id)->toBeNull();
});

test('super admin bisa melepas tautan ONU', function () {
    $olt = oltUntukTautan();
    $onu = onuUntukTautan($olt, 999);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->delete('/olts/'.$olt->id.'/onus/'.$onu->id.'/customer')
        ->assertRedirect(route('olts.onus.pppoe', ['olt' => $olt->id]));

    expect($onu->fresh()->customer_id)->toBeNull();
});

test('melepas tautan ONU milik OLT lain mendapat 404', function () {
    $olt = oltUntukTautan();
    $other = oltUntukTautan('hsgq', '192.0.2.41');
    $onu = onuUntukTautan($other, 999);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->delete('/olts/'.$olt->id.'/onus/'.$onu->id.'/customer')
        ->assertNotFound();

    expect((int) $onu->fresh()->customer_id)->toBe(999);
});

test('halaman pencocokan menampilkan tombol tautkan dan tautan yang ada', function () {
    $olt = oltUntukTautan();
    onuUntukTautan($olt, 999);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get('/olts/'.$olt->id.'/onus/pppoe')
        ->assertOk()
        ->assertSee('Tautkan yang cocok ke pelanggan')
        ->assertSee('Pelanggan #999');
});
