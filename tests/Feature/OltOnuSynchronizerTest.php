<?php

use App\Models\Olt;
use App\Models\OltOnu;
use App\Models\User;
use App\Services\HsgqOnuReader;
use Mockery\MockInterface;

function oltUntukSinkronisasi(string $vendor = 'hsgq'): Olt
{
    return Olt::query()->create([
        'name' => 'OLT Status',
        'vendor' => $vendor,
        'host' => '192.0.2.40',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);
}

function onuUntukSinkronisasi(Olt $olt, int $index, string $mac, ?int $customerId = null): OltOnu
{
    $onu = OltOnu::query()->create([
        'olt_id' => $olt->id,
        'snmp_index' => $index,
        'pon_port' => 1,
        'onu_number' => $index,
        'name' => 'ONU '.$index,
        'mac' => $mac,
        'status_code' => 1,
        'rx_power' => -20.0,
        'synced_at' => now()->subHour(),
    ]);

    if ($customerId !== null) {
        $onu->forceFill(['customer_id' => $customerId, 'linked_by' => 'uji', 'linked_at' => now()])->save();
    }

    return $onu;
}

function barisBacaanSinkronisasi(int $index, string $mac): array
{
    return [
        'snmp_index' => $index,
        'pon_port' => 1,
        'onu_number' => $index,
        'name' => 'ONU '.$index,
        'mac' => $mac,
        'vendor' => null,
        'model' => null,
        'status_code' => 1,
        'rx_power' => -20.0,
    ];
}

test('gagal baca menandai OLT tidak terjangkau dan data ONU lama dipertahankan', function () {
    $olt = oltUntukSinkronisasi();
    onuUntukSinkronisasi($olt, 1, 'aa:bb:cc:dd:ee:01');

    $this->mock(HsgqOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andThrow(new RuntimeException('timeout'));
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertStatus(502)
        ->assertJson(['ok' => false]);

    $olt->refresh();

    expect($olt->failing_since)->not->toBeNull()
        ->and($olt->last_synced_at)->toBeNull()
        ->and($olt->onuDataUncertain())->toBeTrue();

    $this->assertDatabaseHas('olt_onus', ['olt_id' => $olt->id, 'snmp_index' => 1]);
});

test('pembacaan berhasil sesudah gagal menghapus penanda tidak terjangkau', function () {
    $olt = oltUntukSinkronisasi();
    $olt->forceFill(['failing_since' => now()->subMinutes(10), 'needs_resync' => true])->save();

    $this->mock(HsgqOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([barisBacaanSinkronisasi(1, 'aa:bb:cc:dd:ee:01')]);
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync', ['force' => true])
        ->assertOk()
        ->assertJson(['ok' => true, 'count' => 1]);

    $olt->refresh();

    expect($olt->failing_since)->toBeNull()
        ->and($olt->needs_resync)->toBeFalse()
        ->and($olt->last_synced_at)->not->toBeNull()
        ->and($olt->onuDataUncertain())->toBeFalse();
});

test('hasil kosong dari OLT yang punya ONU tidak menghapus data dan memunculkan peringatan', function () {
    $olt = oltUntukSinkronisasi();
    onuUntukSinkronisasi($olt, 1, 'aa:bb:cc:dd:ee:01');
    onuUntukSinkronisasi($olt, 2, 'aa:bb:cc:dd:ee:02');

    $this->mock(HsgqOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([]);
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync')
        ->assertStatus(502)
        ->assertJson(['ok' => false]);

    expect($olt->refresh()->empty_suspect)->toBeTrue();
    expect(OltOnu::query()->where('olt_id', $olt->id)->count())->toBe(2);
});

test('MAC yang berubah pada indeks yang sama melepas tautan pelanggan', function () {
    $olt = oltUntukSinkronisasi();
    $diganti = onuUntukSinkronisasi($olt, 1, 'aa:bb:cc:dd:ee:01', 999);
    $tetap = onuUntukSinkronisasi($olt, 2, 'aa:bb:cc:dd:ee:02', 998);

    $this->mock(HsgqOnuReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([
            barisBacaanSinkronisasi(1, 'aa:bb:cc:dd:ee:ff'),
            barisBacaanSinkronisasi(2, 'aa:bb:cc:dd:ee:02'),
        ]);
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/olts/'.$olt->id.'/onus/sync', ['force' => true])
        ->assertOk()
        ->assertJson(['ok' => true, 'count' => 2]);

    expect($diganti->refresh()->customer_id)->toBeNull()
        ->and($diganti->mac)->toBe('aa:bb:cc:dd:ee:ff')
        ->and($tetap->refresh()->customer_id)->toBe(998);
});

test('super admin dapat mengosongkan data ONU dan admin biasa tidak', function () {
    $olt = oltUntukSinkronisasi();
    onuUntukSinkronisasi($olt, 1, 'aa:bb:cc:dd:ee:01');
    $olt->forceFill(['empty_suspect' => true])->save();

    $admin = User::factory()->create(['role' => 'admin']);
    $admin->olts()->attach($olt->id);

    $this->actingAs($admin)->delete('/olts/'.$olt->id.'/onus')->assertForbidden();
    $this->assertDatabaseHas('olt_onus', ['olt_id' => $olt->id]);

    $this->actingAs(User::factory()->create(['role' => 'super_admin']))
        ->delete('/olts/'.$olt->id.'/onus')
        ->assertRedirect(route('olts.index', ['olt' => $olt->id]));

    $this->assertDatabaseMissing('olt_onus', ['olt_id' => $olt->id]);
    expect($olt->refresh()->empty_suspect)->toBeFalse();
});

test('mengubah host menandai OLT perlu sinkron ulang, mengubah nama tidak', function () {
    $olt = oltUntukSinkronisasi('cdata');
    $super = User::factory()->create(['role' => 'super_admin']);

    $payload = [
        'name' => 'OLT Status Baru',
        'vendor' => 'cdata',
        'host' => '192.0.2.40',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'pon_ports' => 4,
    ];

    $this->actingAs($super)->put('/olts/'.$olt->id, $payload)->assertRedirect();
    expect($olt->refresh()->needs_resync)->toBeFalse();

    $this->actingAs($super)->put('/olts/'.$olt->id, ['host' => '192.0.2.99'] + $payload)->assertRedirect();
    expect($olt->refresh()->needs_resync)->toBeTrue();
});
