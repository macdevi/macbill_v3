<?php

use App\Services\OnuCustomerLinker;

function barisCocokUntukTautan(int $id, string $username): array
{
    return [
        'id' => $id,
        'status' => 'cocok',
        'session' => ['name' => $username],
        'delta' => -8,
        'candidates' => [],
        'name_same' => false,
    ];
}

test('hanya baris cocok dengan satu pelanggan yang ditautkan', function () {
    $rows = [
        barisCocokUntukTautan(1, 'a'),
        ['id' => 2, 'status' => 'perlu_cek', 'session' => ['name' => 'b'], 'delta' => -7, 'candidates' => [], 'name_same' => false],
        ['id' => 3, 'status' => 'tidak_ada', 'session' => null, 'delta' => null, 'candidates' => [], 'name_same' => false],
    ];

    $plan = (new OnuCustomerLinker)->plan($rows, ['a' => [10], 'b' => [11]], []);

    expect($plan['links'])->toBe([1 => 10]);
    expect($plan['skipped']['bukan_cocok'])->toBe(2);
});

test('username tanpa pelanggan atau dimiliki dua pelanggan dilewati', function () {
    $rows = [
        barisCocokUntukTautan(1, 'tidak-ada'),
        barisCocokUntukTautan(2, 'ganda'),
    ];

    $plan = (new OnuCustomerLinker)->plan($rows, ['ganda' => [20, 21]], []);

    expect($plan['links'])->toBe([]);
    expect($plan['skipped']['tanpa_pelanggan'])->toBe(1);
    expect($plan['skipped']['pelanggan_ganda'])->toBe(1);
});

test('tautan lama tidak ditimpa dan pelanggan tidak dipakai dua ONU', function () {
    $rows = [
        barisCocokUntukTautan(1, 'a'),
        barisCocokUntukTautan(5, 'a'),
        barisCocokUntukTautan(6, 'c'),
    ];

    $plan = (new OnuCustomerLinker)->plan(
        $rows,
        ['a' => [10], 'c' => [12]],
        [5 => 10, 6 => 11],
    );

    expect($plan['links'])->toBe([]);
    expect($plan['skipped']['pelanggan_terpakai'])->toBe(1);
    expect($plan['skipped']['sudah_tertaut'])->toBe(1);
    expect($plan['skipped']['berbeda'])->toBe(1);
});

test('dua ONU untuk satu pelanggan hanya menautkan yang pertama', function () {
    $rows = [
        barisCocokUntukTautan(1, 'a'),
        barisCocokUntukTautan(2, 'a'),
    ];

    $plan = (new OnuCustomerLinker)->plan($rows, ['a' => [10]], []);

    expect($plan['links'])->toBe([1 => 10]);
    expect($plan['skipped']['pelanggan_terpakai'])->toBe(1);
});
