<?php

use App\Services\OnuPppoeMatcher;

function onuUji(int $id, ?string $mac, ?string $name = null): array
{
    return ['id' => $id, 'mac' => $mac, 'name' => $name];
}

function sesiUji(string $name, string $callerId): array
{
    return ['name' => $name, 'caller_id' => $callerId, 'address' => '10.0.0.1', 'router' => 'R1'];
}

test('MAC dinormalkan dari berbagai format', function () {
    expect(OnuPppoeMatcher::normalizeMac('AA:BB:CC:DD:EE:70'))->toBe('aabbccddee70')
        ->and(OnuPppoeMatcher::normalizeMac('aa-bb-cc-dd-ee-70'))->toBe('aabbccddee70')
        ->and(OnuPppoeMatcher::normalizeMac('aabb.ccdd.ee70'))->toBe('aabbccddee70')
        ->and(OnuPppoeMatcher::normalizeMac('aa:bb:cc'))->toBeNull()
        ->and(OnuPppoeMatcher::normalizeMac(null))->toBeNull();
});

test('ONU cocok bila caller ID sama dengan MAC dikurangi 8', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70', 'Contoh')],
        [sesiUji('0001User-Client_Contoh', 'AA:BB:CC:DD:EE:68')],
    );

    expect($hasil['rows'][0]['status'])->toBe('cocok')
        ->and($hasil['rows'][0]['session']['name'])->toBe('0001User-Client_Contoh')
        ->and($hasil['rows'][0]['delta'])->toBe(-8)
        ->and($hasil['rows'][0]['name_same'])->toBeFalse()
        ->and($hasil['stats']['cocok'])->toBe(1)
        ->and($hasil['deltas'])->toBe([-8 => 1]);
});

test('nama sudah sama ditandai', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70', '0001User-Client_Contoh')],
        [sesiUji('0001User-Client_Contoh', 'aa:bb:cc:dd:ee:68')],
    );

    expect($hasil['rows'][0]['name_same'])->toBeTrue();
});

test('dua ONU dengan lima oktet sama dipisahkan oleh selisih tepat', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'e4:2d:7b:af:9d:28'), onuUji(2, 'e4:2d:7b:af:9d:18')],
        [sesiUji('A', 'e4:2d:7b:af:9d:20'), sesiUji('B', 'e4:2d:7b:af:9d:10')],
    );

    expect($hasil['rows'][0]['status'])->toBe('cocok')
        ->and($hasil['rows'][0]['session']['name'])->toBe('A')
        ->and($hasil['rows'][1]['status'])->toBe('cocok')
        ->and($hasil['rows'][1]['session']['name'])->toBe('B');
});

test('pengurangan dengan peminjaman antar oktet tetap cocok', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ef:04')],
        [sesiUji('Pinjam', 'aa:bb:cc:dd:ee:fc')],
    );

    expect($hasil['rows'][0]['status'])->toBe('cocok')
        ->and($hasil['rows'][0]['session']['name'])->toBe('Pinjam');
});

test('selisih yang diterima dengan awalan unik dianggap cocok', function () {
    foreach ([0, 1, -7, -6] as $selisih) {
        $callerId = sprintf('aa:bb:cc:dd:ee:%02x', 0x70 + $selisih);

        $hasil = (new OnuPppoeMatcher)->match(
            [onuUji(1, 'aa:bb:cc:dd:ee:70')],
            [sesiUji('Diterima', $callerId)],
        );

        expect($hasil['rows'][0]['status'])->toBe('cocok')
            ->and($hasil['rows'][0]['delta'])->toBe($selisih)
            ->and($hasil['rows'][0]['session']['name'])->toBe('Diterima');
    }
});

test('selisih di luar daftar yang diterima ditandai perlu cek', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70')],
        [sesiUji('Lain', 'aa:bb:cc:dd:ee:75')],
    );

    expect($hasil['rows'][0]['status'])->toBe('perlu_cek')
        ->and($hasil['rows'][0]['delta'])->toBe(5)
        ->and($hasil['rows'][0]['session']['name'])->toBe('Lain');
});

test('selisih yang diterima tetap ambigu bila dua ONU berawalan sama', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70'), onuUji(2, 'aa:bb:cc:dd:ee:78')],
        [sesiUji('X', 'aa:bb:cc:dd:ee:71')],
    );

    expect($hasil['rows'][0]['status'])->toBe('ambigu')
        ->and($hasil['rows'][0]['session'])->toBeNull()
        ->and($hasil['rows'][1]['status'])->toBe('ambigu');
});

test('kandidat tidak pasti untuk beberapa ONU berawalan sama ditandai ambigu', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70'), onuUji(2, 'aa:bb:cc:dd:ee:78')],
        [sesiUji('X', 'aa:bb:cc:dd:ee:75')],
    );

    expect($hasil['rows'][0]['status'])->toBe('ambigu')
        ->and($hasil['rows'][0]['session'])->toBeNull()
        ->and($hasil['rows'][0]['candidates'])->toBe(['X'])
        ->and($hasil['rows'][1]['status'])->toBe('ambigu');
});

test('ONU tanpa sesi dan tanpa MAC dilaporkan terpisah', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70'), onuUji(2, null)],
        [],
    );

    expect($hasil['rows'][0]['status'])->toBe('tidak_ada')
        ->and($hasil['rows'][1]['status'])->toBe('tanpa_mac')
        ->and($hasil['stats']['tidak_ada'])->toBe(1)
        ->and($hasil['stats']['tanpa_mac'])->toBe(1);
});

test('sesi ganda dengan nama sama dihitung satu', function () {
    $hasil = (new OnuPppoeMatcher)->match(
        [onuUji(1, 'aa:bb:cc:dd:ee:70')],
        [sesiUji('Sama', 'aa:bb:cc:dd:ee:68'), sesiUji('Sama', 'AA:BB:CC:DD:EE:68')],
    );

    expect($hasil['rows'][0]['status'])->toBe('cocok');
});
