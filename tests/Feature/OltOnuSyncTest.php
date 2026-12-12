<?php

use App\Models\Olt;
use App\Models\User;
use App\Services\CdataOnuReader;
use App\Services\HsgqOnuReader;
use App\Services\JolinkOnuReader;
use Mockery\MockInterface;

function oltUntukSinkron(string $vendor = 'hsgq'): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Sinkron',
        'vendor' => $vendor,
        'host' => '192.0.2.20',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

test('sinkron menyimpan ONU dan permintaan berikutnya dilewati selama data masih baru', function () {
    $olt = oltUntukSinkron();

    $this->mock(HsgqOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([[
            'snmp_index' => 16777480,
            'pon_port' => 1,
            'onu_number' => 8,
            'name' => 'P wawan',
            'mac' => 'c0:d0:ff:2a:6a:70',
            'vendor' => null,
            'model' => null,
            'status_code' => 1,
            'rx_power' => -21.54,
        ]]);
    });

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertOk()
        ->assertJson(['ok' => true, 'skipped' => false, 'count' => 1]);

    $this->actingAs($user)
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertOk()
        ->assertJson(['ok' => true, 'skipped' => true]);

    $this->actingAs($user)
        ->get('/olts/'.$olt->id.'/onus/table')
        ->assertOk()
        ->assertSee('P wawan')
        ->assertSee('c0:d0:ff:2a:6a:70');
});

test('sinkron OLT C-Data memakai pembaca C-Data dan menyimpan ONU offline tanpa Rx', function () {
    $olt = oltUntukSinkron('cdata');

    $this->mock(CdataOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([
            [
                'snmp_index' => 21495809,
                'pon_port' => 1,
                'onu_number' => 1,
                'name' => 'T.Rudy',
                'mac' => '1c:25:e1:5b:83:2a',
                'vendor' => null,
                'model' => null,
                'status_code' => 1,
                'rx_power' => -16.7,
            ],
            [
                'snmp_index' => 21508123,
                'pon_port' => 4,
                'onu_number' => 27,
                'name' => null,
                'mac' => 'd4:7e:e4:7a:98:10',
                'vendor' => null,
                'model' => null,
                'status_code' => 2,
                'rx_power' => null,
            ],
        ]);
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertOk()
        ->assertJson(['ok' => true, 'skipped' => false, 'count' => 2]);

    $this->assertDatabaseHas('olt_onus', [
        'olt_id' => $olt->id,
        'snmp_index' => 21508123,
        'status_code' => 2,
        'rx_power' => null,
    ]);
});

test('sinkron OLT Jo-Link memakai pembaca Jo-Link dan menyimpan serial serta jarak kosong', function () {
    $olt = oltUntukSinkron('jolink');

    $this->mock(JolinkOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([[
            'snmp_index' => 1001,
            'pon_port' => 1,
            'onu_number' => 1,
            'name' => '008.GarasiHari',
            'mac' => 'ZTEGc85e0d08',
            'vendor' => 'ZTEG',
            'model' => 'F609V5.3',
            'status_code' => 1,
            'rx_power' => -18.04,
            'distance_m' => null,
        ]]);
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertOk()
        ->assertJson(['ok' => true, 'skipped' => false, 'count' => 1]);

    $this->assertDatabaseHas('olt_onus', [
        'olt_id' => $olt->id,
        'snmp_index' => 1001,
        'name' => '008.GarasiHari',
        'status_code' => 1,
        'distance_m' => null,
    ]);
});

test('sinkron ditolak untuk OLT yang belum punya pembaca ONU', function () {
    $olt = oltUntukSinkron('lain');

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertStatus(422)
        ->assertJson(['ok' => false]);
});

test('alamat daftar ONU lama diarahkan ke halaman OLT dengan tab terpilih', function () {
    $olt = oltUntukSinkron();

    $this->actingAs(User::factory()->create())
        ->get('/olts/'.$olt->id.'/onus')
        ->assertRedirect(route('olts.index', ['olt' => $olt->id]));
});
