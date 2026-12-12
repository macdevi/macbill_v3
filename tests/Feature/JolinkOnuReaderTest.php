<?php

use App\Models\Olt;
use App\Services\JolinkOnuReader;

test('pembaca Jo-Link memetakan fase, serial, nama, model, dan Rx dari tabel GPON V-SOL', function () {
    $base = '1.3.6.1.4.1.37950.1.1.6.1.1';

    $tables = [
        $base.'.1.1.5' => [
            $base.'.1.1.5.1.1' => '3',
            $base.'.1.1.5.1.2' => '6',
        ],
        $base.'.2.1.5' => [
            $base.'.2.1.5.1.1' => 'ZTEGc85e0d08',
            $base.'.2.1.5.1.2' => 'ZTEGc85e0d09',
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
    ];

    $reader = Mockery::mock(JolinkOnuReader::class)->makePartial();
    $reader->shouldAllowMockingProtectedMethods();
    $reader->shouldReceive('walk')->andReturnUsing(
        fn (Olt $olt, string $oid): array => $tables[$oid] ?? [],
    );

    $rows = $reader->read(new Olt);

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray([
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
        ])
        ->and($rows[1])->toMatchArray([
            'snmp_index' => 1002,
            'name' => 'GPON0/1:2',
            'status_code' => 2,
            'rx_power' => null,
            'vendor' => null,
        ]);
});
