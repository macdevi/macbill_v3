<?php

use App\Services\OnuPppoeMatcher;

test('ringkasan menghitung ulang status dan selisih dari baris yang tersisa', function () {
    $baris = [
        ['id' => 1, 'status' => 'cocok', 'session' => null, 'delta' => -8, 'candidates' => [], 'name_same' => false],
        ['id' => 2, 'status' => 'perlu_cek', 'session' => null, 'delta' => 1, 'candidates' => [], 'name_same' => false],
        ['id' => 3, 'status' => 'cocok', 'session' => null, 'delta' => -8, 'candidates' => [], 'name_same' => false],
    ];

    $ringkasan = (new OnuPppoeMatcher)->summarize($baris);

    expect($ringkasan['stats']['cocok'])->toBe(2)
        ->and($ringkasan['stats']['perlu_cek'])->toBe(1)
        ->and($ringkasan['stats']['ambigu'])->toBe(0)
        ->and($ringkasan['deltas'])->toBe([-8 => 2, 1 => 1]);
});

test('ringkasan baris kosong menghasilkan semua status nol', function () {
    $ringkasan = (new OnuPppoeMatcher)->summarize([]);

    expect(array_sum($ringkasan['stats']))->toBe(0)
        ->and($ringkasan['deltas'])->toBe([]);
});
