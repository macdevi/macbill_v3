<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;
use App\Services\OnuDeviceCatalog;

test('katalog memetakan kode yang dikenal dan membiarkan yang belum dikenal', function () {
    expect(OnuDeviceCatalog::brand('ZTEG'))->toBe('ZTE')
        ->and(OnuDeviceCatalog::brand('hwtc'))->toBe('Huawei')
        ->and(OnuDeviceCatalog::brand('CIOT'))->toBe('CIOT')
        ->and(OnuDeviceCatalog::brand(null))->toBe('-')
        ->and(OnuDeviceCatalog::model('F477'))->toBe('ZXHN F477')
        ->and(OnuDeviceCatalog::model('GM21'))->toBe('GM21')
        ->and(OnuDeviceCatalog::model(''))->toBe('-');
});

test('daftar ONU menampilkan perangkat dan jarak dengan urutan kolom yang diminta', function () {
    $olt = Olt::query()->create([
        'name' => 'OLT Perangkat',
        'vendor' => 'cdata',
        'host' => '192.0.2.60',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);

    OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => 21495809,
        'pon_port' => 1,
        'onu_number' => 1,
        'name' => 'T.Rudy',
        'mac' => '1c:25:e1:5b:83:2a',
        'vendor' => 'ZTE',
        'model' => 'F477',
        'status_code' => 1,
        'rx_power' => -16.7,
        'distance_m' => 1695,
        'synced_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->get(route('olts.index', ['olt' => $olt->id]))
        ->assertOk()
        ->assertDontSee('<th>Merk</th>', false)
        ->assertSeeInOrder([
            '<th>ONU</th>',
            '<th>Pelanggan</th>',
            '<th>Jarak</th>',
            '<th>Rx</th>',
            '<th>Perangkat</th>',
            '<th>Status</th>',
            '<th>MAC</th>',
        ], false)
        ->assertSee('ZXHN F477')
        ->assertSee('1.695 m')
        ->assertSee('T.Rudy');
});
