<?php

use App\Models\OltOnu;
use App\Services\HsgqOnuReader;

it('mengubah MAC teks heksadesimal ke format titik dua', function () {
    expect(HsgqOnuReader::normalizeMac('C0 D0 FF 2A 6A 70'))->toBe('c0:d0:ff:2a:6a:70');
    expect(HsgqOnuReader::normalizeMac('Hex-STRING: C0 D0 FF 2A 6A 70 '))->toBe('c0:d0:ff:2a:6a:70');
});

it('mengubah MAC mentah 6 byte', function () {
    expect(HsgqOnuReader::normalizeMac(hex2bin('c0d0ff2a6a70')))->toBe('c0:d0:ff:2a:6a:70');
});

it('menolak MAC yang tidak valid', function () {
    expect(HsgqOnuReader::normalizeMac(''))->toBeNull();
    expect(HsgqOnuReader::normalizeMac('abc'))->toBeNull();
});

it('menilai level redaman Rx', function () {
    expect((new OltOnu(['rx_power' => -21.54]))->rxLevel())->toBe('ok');
    expect((new OltOnu(['rx_power' => -25.5]))->rxLevel())->toBe('warn');
    expect((new OltOnu(['rx_power' => -28.0]))->rxLevel())->toBe('bad');
    expect((new OltOnu(['rx_power' => null]))->rxLevel())->toBe('none');
});
