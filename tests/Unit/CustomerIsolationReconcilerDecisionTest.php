<?php

use App\Services\CustomerIsolationReconciler;

test('buka isolir dianggap terjadi bila profil router sudah normal', function () {
    expect(CustomerIsolationReconciler::decide('restore', 'Bronze', 'Bronze', 'NUNGGAK'))
        ->toBe('applied');
});

test('buka isolir dianggap belum terjadi bila profil router masih isolir', function () {
    expect(CustomerIsolationReconciler::decide('restore', 'NUNGGAK', 'Bronze', 'NUNGGAK'))
        ->toBe('not_applied');
});

test('isolir dianggap terjadi bila profil router sudah profil isolir', function () {
    expect(CustomerIsolationReconciler::decide('isolate', 'NUNGGAK', 'Bronze', 'NUNGGAK'))
        ->toBe('applied');
});

test('isolir dianggap belum terjadi bila profil router masih normal', function () {
    expect(CustomerIsolationReconciler::decide('isolate', 'Bronze', 'Bronze', 'NUNGGAK'))
        ->toBe('not_applied');
});

test('profil tidak dikenal atau pemetaan tidak valid tetap tidak pasti', function () {
    expect(CustomerIsolationReconciler::decide('restore', 'Silver', 'Bronze', 'NUNGGAK'))->toBe('unknown')
        ->and(CustomerIsolationReconciler::decide('restore', 'Bronze', 'Bronze', 'Bronze'))->toBe('unknown')
        ->and(CustomerIsolationReconciler::decide('restore', 'Bronze', '', 'NUNGGAK'))->toBe('unknown');
});
