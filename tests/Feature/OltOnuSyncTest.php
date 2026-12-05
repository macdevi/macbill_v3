<?php

use App\Models\Olt;
use App\Models\User;
use App\Services\HsgqOnuReader;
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

test('sinkron ditolak untuk OLT selain HSGQ', function () {
    $olt = oltUntukSinkron('cdata');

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
