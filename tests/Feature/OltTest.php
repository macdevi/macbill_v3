<?php

use App\Models\Olt;
use App\Models\User;
use App\Services\OltSnmpReader;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

test('tamu diarahkan ke halaman login', function () {
    $this->get('/olts')->assertRedirect('/login');
});

test('admin dapat menyimpan OLT dan community terenkripsi', function () {
    $response = $this->actingAs(User::factory()->create())
        ->post('/olts', [
            'name' => 'OLT Pusat',
            'vendor' => 'hsgq',
            'host' => '192.0.2.10',
            'snmp_port' => 161,
            'snmp_version' => '2c',
            'snmp_community' => 'rahasia-test',
            'pon_ports' => 8,
        ]);

    $olt = Olt::query()->firstOrFail();

    $response->assertRedirect(route('olts.index', ['olt' => $olt->id]));

    expect($olt->snmp_community)->toBe('rahasia-test')
        ->and(DB::table('olts')->value('snmp_community'))->not->toBe('rahasia-test');
});

test('merek dan host yang tidak valid ditolak', function () {
    $this->actingAs(User::factory()->create())
        ->post('/olts', [
            'name' => 'OLT Salah',
            'vendor' => 'tidak-ada',
            'host' => 'http://192.0.2.10:8080',
            'snmp_port' => 161,
            'snmp_version' => '2c',
            'snmp_community' => 'x',
        ])
        ->assertSessionHasErrors(['vendor', 'host']);

    expect(Olt::query()->count())->toBe(0);
});

test('cek status menyimpan hasil pembacaan SNMP di sesi', function () {
    $olt = Olt::query()->create([
        'name' => 'OLT Uji',
        'vendor' => 'cdata',
        'host' => '192.0.2.11',
        'snmp_port' => 161,
        'snmp_version' => '2c',
        'snmp_community' => 'public-test',
    ]);

    $this->mock(OltSnmpReader::class, function (MockInterface $mock) {
        $mock->shouldReceive('read')->once()->andReturn([
            'name' => 'OLT-TEST',
            'description' => 'Perangkat uji',
            'uptime' => '1 hari 2 jam 3 menit',
            'interfaces' => [['name' => 'pon1', 'up' => true]],
        ]);
    });

    $this->actingAs(User::factory()->create())
        ->post('/olts/'.$olt->id.'/status')
        ->assertRedirect(route('olts.index', ['olt' => $olt->id]))
        ->assertSessionHas('olt_status.ok', true);
});

test('halaman OLT menampilkan tab untuk setiap OLT', function () {
    foreach (['OLT Satu' => 'hsgq', 'OLT Dua' => 'cdata'] as $name => $vendor) {
        Olt::query()->create([
            'name' => $name,
            'vendor' => $vendor,
            'host' => '192.0.2.12',
            'snmp_port' => 161,
            'snmp_version' => '2c',
            'snmp_community' => 'public-test',
        ]);
    }

    $this->actingAs(User::factory()->create())
        ->get('/olts')
        ->assertOk()
        ->assertSee('OLT Satu')
        ->assertSee('OLT Dua');
});
