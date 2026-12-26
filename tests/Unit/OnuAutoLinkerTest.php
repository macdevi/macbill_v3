<?php

use App\Services\OnuAutoLinker;

function barisUntukPenautOtomatis(int $id, string $username, int $delta = -8, string $status = 'cocok'): array
{
    return [
        'id' => $id,
        'status' => $status,
        'session' => ['name' => $username],
        'delta' => $delta,
        'candidates' => [],
        'name_same' => false,
    ];
}

test('baris cocok dengan selisih tepat tetap dipakai', function () {
    $rows = OnuAutoLinker::eligibleRows([barisUntukPenautOtomatis(1, 'a')], ['a' => [10]], [], []);

    expect($rows)->toHaveCount(1);
    expect($rows[0]['status'])->toBe('cocok');
});

test('selisih selain tepat diturunkan menjadi perlu_cek', function () {
    $rows = OnuAutoLinker::eligibleRows([barisUntukPenautOtomatis(1, 'a', -7)], ['a' => [10]], [], []);

    expect($rows)->toHaveCount(1);
    expect($rows[0]['status'])->toBe('perlu_cek');
});

test('ONU dengan tautan manual dikeluarkan dari rencana', function () {
    $rows = OnuAutoLinker::eligibleRows(
        [barisUntukPenautOtomatis(1, 'a'), barisUntukPenautOtomatis(2, 'b')],
        ['a' => [10], 'b' => [11]],
        [1],
        [],
    );

    expect(array_column($rows, 'id'))->toBe([2]);
});

test('pelanggan milik tautan manual tidak diambil ONU lain', function () {
    $rows = OnuAutoLinker::eligibleRows(
        [barisUntukPenautOtomatis(1, 'a'), barisUntukPenautOtomatis(2, 'b')],
        ['a' => [10], 'b' => [11]],
        [],
        [10],
    );

    expect(array_column($rows, 'id'))->toBe([2]);
});
