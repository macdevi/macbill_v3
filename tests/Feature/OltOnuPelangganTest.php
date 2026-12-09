<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;

function oltUntukKolomPelanggan(): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Kolom Pelanggan',
        'vendor' => 'cdata',
        'host' => '192.0.2.50',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

function onuUntukKolomPelanggan(Olt $olt, ?int $customerId = null): OltOnu
{
    $onu = OltOnu::query()->create([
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

    if ($customerId !== null) {
        $onu->forceFill(['customer_id' => $customerId])->save();
    }

    return $onu;
}

test('daftar ONU punya kolom pelanggan dan memberi strip bila belum tertaut', function () {
    $olt = oltUntukKolomPelanggan();
    onuUntukKolomPelanggan($olt);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id]))
        ->assertOk()
        ->assertSee('<th>Pelanggan</th>', false)
        ->assertSee('T.Rudy');
});

test('daftar ONU tidak error bila pelanggan yang tertaut sudah tidak ada', function () {
    $olt = oltUntukKolomPelanggan();
    onuUntukKolomPelanggan($olt, 987654);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id]))
        ->assertOk()
        ->assertSee('T.Rudy');
});

test('pencarian ONU ikut mencari lewat pelanggan tanpa error', function () {
    $olt = oltUntukKolomPelanggan();
    onuUntukKolomPelanggan($olt, 987654);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id, 'q' => 'zzz-tidak-ada']))
        ->assertOk()
        ->assertSee('Tidak ada ONU yang cocok');

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id, 'q' => 'T.Rudy']))
        ->assertOk()
        ->assertSee('T.Rudy');
});
