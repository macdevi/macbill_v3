<?php

use App\Models\BillingReceipt;
use App\Models\Expense;
use App\Models\User;
use App\Services\DashboardSummary;
use App\Services\InvoicePeriod;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function runningBalanceSeed(BillingLedgerTestCase $case, User $user): void
{
    $customer = $case->ledgerCustomer();
    $today = InvoicePeriod::today()->format('Y-m-d');

    foreach ([[1000000, 30], [110000, 10]] as [$amount, $minutes]) {
        BillingReceipt::create([
            'request_key' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'kind' => 'installation',
            'amount' => $amount,
            'method' => 'cash',
            'paid_on' => $today,
            'status' => 'active',
            'recorded_by' => $user->id,
            'recorded_by_name' => $user->name,
            'created_at' => now()->subMinutes($minutes),
        ]);
    }

    Expense::create([
        'request_key' => (string) Str::uuid(),
        'spent_on' => $today,
        'category' => 'listrik',
        'amount' => 200000,
        'method' => 'cash',
        'description' => 'Pengeluaran uji saldo berjalan',
        'status' => 'active',
        'recorded_by' => $user->id,
        'recorded_by_name' => $user->name,
        'created_at' => now()->subMinutes(20),
    ]);
}

test('saldo berjalan dihitung mundur dari saldo akhir periode', function () {
    $user = User::factory()->createQuietly();
    runningBalanceSeed($this, $user);

    $summary = app(DashboardSummary::class)
        ->forMonth(InvoicePeriod::today()->format('Y-m'));

    expect($summary['finance']['cash_difference'])->toBe(910000)
        ->and($summary['transactions']->pluck('amount')->all())
        ->toBe([110000, 200000, 1000000])
        ->and($summary['transactions']->pluck('balance_after')->all())
        ->toBe([910000, 800000, 1000000]);
});

test('dashboard menampilkan saldo setelah setiap transaksi', function () {
    $user = User::factory()->createQuietly();
    Gate::define('access-billing', fn ($user) => true);
    Gate::define('manage-system', fn ($user) => false);
    runningBalanceSeed($this, $user);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Saldo Rp910.000')
        ->assertSee('Saldo Rp800.000')
        ->assertSee('Saldo Rp1.000.000');
});
