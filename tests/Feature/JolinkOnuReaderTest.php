<?php

use App\Models\Olt;
use App\Services\JolinkOnuReader;

test('pembaca Jo-Link memetakan fase, nama, model, Rx, dan MAC dari tabel OLT', function () {
    $base = '1.3.6.1.4.1.37950.1.1.6.1.1';
    $fdb = '1.3.6.1.4.1.37950.1.1.5.10.3.5.1';

    $tables = [
        $base.'.1.1.5' => [
            $base.'.1.1.5.1.1' => '3',
            $base.'.1.1.5.1.2' => '6',
            $base.'.1.1.5.1.3' => '3',
            $base.'.1.1.5.1.4' => '3',
        ],
        $base.'.2.1.6' => [
            $base.'.2.1.6.1.1' => 'F609V5.3',
            $base.'.2.1.6.1.2' => 'F609V5.3',
        ],
        $base.'.4.1.3' => [
            $base.'.4.1.3.1.1' => 'ZTEG',
        ],
        $base.'.4.1.24' => [
            $base.'.4.1.24.1.1' => '"008.GarasiHari"',
        ],
        $base.'.3.1.7' => [
            $base.'.3.1.7.1.1' => '-18.04',
            $base.'.3.1.7.1.2' => '0.00',
        ],
        $fdb.'.3' => [
            $fdb.'.3.0' => '5C:92:5E:B1:15:6D',
            $fdb.'.3.1' => '"58:d9:d5:82:75:98"',
            $fdb.'.3.2' => '08:40:f3:2b:29:28',
            $fdb.'.3.3' => '58:d9:d5:82:75:98',
            $fdb.'.3.4' => 'bukan-mac',
            $fdb.'.3.5' => 'aa:bb:cc:dd:ee:01',
        ],
        $fdb.'.5' => [
            $fdb.'.5.0' => '"1:1"',
            $fdb.'.5.1' => '1:3',
            $fdb.'.5.2' => '1:3',
            $fdb.'.5.3' => '1:3',
            $fdb.'.5.4' => '1:4',
            $fdb.'.5.5' => 'bukan-port',
        ],
    ];

    $reader = Mockery::mock(JolinkOnuReader::class)->makePartial();
    $reader->shouldAllowMockingProtectedMethods();
    $reader->shouldReceive('walk')->andReturnUsing(
        fn (Olt $olt, string $oid): array => $tables[$oid] ?? [],
    );

    $rows = $reader->read(new Olt);

    expect($rows)->toHaveCount(4)
        ->and($rows[0])->toMatchArray([
            'snmp_index' => 1001,
            'pon_port' => 1,
            'onu_number' => 1,
            'name' => '008.GarasiHari',
            'mac' => '5c:92:5e:b1:15:6d',
            'vendor' => 'ZTEG',
            'model' => 'F609V5.3',
            'status_code' => 1,
            'rx_power' => -18.04,
            'distance_m' => null,
        ])
        ->and($rows[1])->toMatchArray([
            'snmp_index' => 1002,
            'name' => 'GPON0/1:2',
            'mac' => null,
            'status_code' => 2,
            'rx_power' => null,
            'vendor' => null,
        ])
        ->and($rows[2]['mac'])->toBeNull()
        ->and($rows[3]['mac'])->toBeNull();
});

test('pembaca Jo-Link hanya mengisi MAC bila ONU punya tepat satu MAC berbeda', function () {
    $base = '1.3.6.1.4.1.37950.1.1.6.1.1';
    $fdb = '1.3.6.1.4.1.37950.1.1.5.10.3.5.1';

    $tables = [
        $base.'.1.1.5' => [
            $base.'.1.1.5.1.7' => '3',
            $base.'.1.1.5.1.8' => '3',
        ],
        $fdb.'.3' => [
            $fdb.'.3.0' => '58:d9:d5:82:75:98',
            $fdb.'.3.1' => '58:d9:d5:82:75:98',
            $fdb.'.3.2' => '48:a6:4e:c2:86:11',
            $fdb.'.3.3' => '48:a6:4e:63:1f:df',
        ],
        $fdb.'.5' => [
            $fdb.'.5.0' => '1:7',
            $fdb.'.5.1' => '1:7',
            $fdb.'.5.2' => '1:8',
            $fdb.'.5.3' => '1:8',
        ],
    ];

    $reader = Mockery::mock(JolinkOnuReader::class)->makePartial();
    $reader->shouldAllowMockingProtectedMethods();
    $reader->shouldReceive('walk')->andReturnUsing(
        fn (Olt $olt, string $oid): array => $tables[$oid] ?? [],
    );

    $rows = $reader->read(new Olt);

    expect($rows[0]['mac'])->toBe('58:d9:d5:82:75:98')
        ->and($rows[1]['mac'])->toBeNull();
});
