<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

test('header dasbor menampilkan nama bisnis, pengguna, dan tanggal', function () {
    $user = User::factory()->createQuietly(['name' => 'Admin Header Uji']);
    Gate::define('access-billing', fn ($user) => true);
    Gate::define('manage-system', fn ($user) => false);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('billing-header-brand', false)
        ->assertSee('billing-header-meta', false)
        ->assertSee('Admin Header Uji');
});
