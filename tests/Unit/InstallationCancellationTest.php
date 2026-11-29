<?php

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\CustomerNetworkAction;
use App\Models\Expense;
use App\Models\InstallationCancellation;
use App\Models\User;
use App\Services\CustomerPppActionGateway;
use App\Services\DashboardSummary;
use App\Services\InstallationCancellationService;
use App\Services\InvoicePeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function cancelTestScenario(BillingLedgerTestCase $case, User $user, string $provision = 'rejected'): Customer
{
    $customer = $case->ledgerCustomer();
    $key = (string) Str::uuid();
    $today = InvoicePeriod::today()->format('Y-m-d');

    CustomerNetworkAction::create([
        'request_key' => $key,
        'customer_id' => $customer->id,
        'kind' => 'provision',
        'status' => $provision,
        'actor_id' => $user->id,
        'actor_name' => $user->name,
        'reason' => 'Uji pasang baru',
        'context' => [],
    ]);

    BillingReceipt::create([
        'request_key' => $key,
        'customer_id' => $customer->id,
        'kind' => 'installation',
        'amount' => 100000,
        'method' => 'cash',
        'paid_on' => $today,
        'status' => 'active',
        'recorded_by' => $user->id,
        'recorded_by_name' => $user->name,
    ]);

    Expense::create([
        'request_key' => Uuid::uuid5(Uuid::NAMESPACE_OID, $key.':modal')->toString(),
        'spent_on' => $today,
        'category' => 'perangkat',
        'amount' => 50000,
        'method' => 'cash',
        'description' => 'Modal pemasangan baru: '.$customer->name,
        'status' => 'active',
        'recorded_by' => $user->id,
        'recorded_by_name' => $user->name,
    ]);

    return $customer;
}

function cancelTestPayload(Customer $customer, array $extra = []): array
{
    return array_replace([
        'request_key' => (string) Str::uuid(),
        'refund_amount' => 100000,
        'device_value' => 50000,
        'reason' => 'Pelanggan batal sebelum pemasangan',
        'confirm_username' => $customer->pppoe_username,
    ], $extra);
}

beforeEach(function () {
    $this->cancelUser = User::factory()->createQuietly();
});

test('pembatalan penuh mencatat entri pembalik dan total kembali nol', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    $status = app(InstallationCancellationService::class)
        ->cancel($customer, $this->cancelUser, cancelTestPayload($customer));

    expect($status)->toBe('succeeded')
        ->and(Customer::withTrashed()->find($customer->id)->trashed())->toBeTrue()
        ->and(InstallationCancellation::count())->toBe(1)
        ->and(BillingReceipt::where('kind', 'installation')->first()->status)->toBe('active')
        ->and(Expense::where('category', 'perangkat')->first()->status)->toBe('active')
        ->and(Expense::where('category', 'pembatalan')->first()->amount)->toBe(100000)
        ->and(Expense::where('category', 'pembatalan')->first()->category_label)
        ->toBe('Pembatalan pemasangan')
        ->and(BillingReceipt::where('kind', 'install_reversal')->first()->amount)->toBe(50000);

    $summary = app(DashboardSummary::class)
        ->forMonth(InvoicePeriod::today()->format('Y-m'));

    expect($summary['finance']['cash_in'])->toBe(150000)
        ->and($summary['finance']['expenses'])->toBe(150000)
        ->and($summary['finance']['cash_difference'])->toBe(0)
        ->and($summary['cancellations'])->toBe(['refund' => 100000, 'device' => 50000]);
});

test('uang ditahan sebagian dan perangkat tidak kembali', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    app(InstallationCancellationService::class)->cancel(
        $customer,
        $this->cancelUser,
        cancelTestPayload($customer, ['refund_amount' => 80000, 'device_value' => 0])
    );

    expect(Expense::where('category', 'pembatalan')->first()->amount)->toBe(80000)
        ->and(BillingReceipt::where('kind', 'install_reversal')->count())->toBe(0);
});

test('dengan akun router, entri dicatat setelah router berhasil', function () {
    $customer = cancelTestScenario($this, $this->cancelUser, 'succeeded');

    $this->mock(CustomerPppActionGateway::class, function ($mock) {
        $mock->shouldReceive('removeAccount')->once()->andReturnUsing(
            function ($router, $username, $beforeWrite) {
                $beforeWrite([
                    'account_id' => '*1',
                    'username' => $username,
                    'session_count' => 0,
                ]);

                return [
                    'absent' => false,
                    'removed' => true,
                    'reset_sessions' => 0,
                    'verified_at' => now()->toIso8601String(),
                ];
            }
        );
    });

    $status = app(InstallationCancellationService::class)
        ->cancel($customer, $this->cancelUser, cancelTestPayload($customer));

    expect($status)->toBe('succeeded')
        ->and(CustomerNetworkAction::where('kind', 'remove_account')->first()->status)
        ->toBe('succeeded')
        ->and(InstallationCancellation::first()->mode)->toBe('billing_router')
        ->and(Expense::where('category', 'pembatalan')->count())->toBe(1);
});

test('router menolak: tidak ada entri keuangan dan pelanggan tetap ada', function () {
    $customer = cancelTestScenario($this, $this->cancelUser, 'succeeded');

    $this->mock(CustomerPppActionGateway::class, function ($mock) {
        $mock->shouldReceive('removeAccount')->once()
            ->andThrow(new RuntimeException('router tidak terjangkau'));
    });

    $status = app(InstallationCancellationService::class)
        ->cancel($customer, $this->cancelUser, cancelTestPayload($customer));

    expect($status)->toBe('rejected')
        ->and(Customer::withTrashed()->find($customer->id)->trashed())->toBeFalse()
        ->and(InstallationCancellation::count())->toBe(0)
        ->and(Expense::where('category', 'pembatalan')->count())->toBe(0)
        ->and(BillingReceipt::where('kind', 'install_reversal')->count())->toBe(0);
});

test('lewat 7 hari ditolak', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    DB::table('customers')->where('id', $customer->id)
        ->update(['created_at' => now()->subDays(8)]);

    expect(fn () => app(InstallationCancellationService::class)->cancel(
        $customer->fresh(),
        $this->cancelUser,
        cancelTestPayload($customer)
    ))->toThrow(ValidationException::class);

    expect(InstallationCancellation::count())->toBe(0);
});

test('pelanggan yang sudah punya tagihan ditolak', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);
    $this->ledgerInvoice($customer);

    expect(fn () => app(InstallationCancellationService::class)->cancel(
        $customer,
        $this->cancelUser,
        cancelTestPayload($customer)
    ))->toThrow(ValidationException::class);

    expect(Customer::withTrashed()->find($customer->id)->trashed())->toBeFalse();
});

test('angka melebihi nota atau modal dan username salah ditolak', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);
    $service = app(InstallationCancellationService::class);

    expect(fn () => $service->cancel(
        $customer,
        $this->cancelUser,
        cancelTestPayload($customer, ['refund_amount' => 100001])
    ))->toThrow(ValidationException::class);

    expect(fn () => $service->cancel(
        $customer,
        $this->cancelUser,
        cancelTestPayload($customer, ['device_value' => 50001])
    ))->toThrow(ValidationException::class);

    expect(fn () => $service->cancel(
        $customer,
        $this->cancelUser,
        cancelTestPayload($customer, ['confirm_username' => 'salah'])
    ))->toThrow(ValidationException::class);

    expect(InstallationCancellation::count())->toBe(0);
});

test('halaman riwayat menampilkan tombol batalkan untuk pelanggan yang memenuhi syarat', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    $this->actingAs($this->cancelUser)
        ->get(route('pasang-baru.index'))
        ->assertOk()
        ->assertSee('data-pb-cancel-open', false)
        ->assertSee(route('pasang-baru.cancel', $customer), false);
});

test('pembatalan lewat HTTP mengalihkan dengan pesan sukses', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    $this->actingAs($this->cancelUser)
        ->post(route('pasang-baru.cancel', $customer), cancelTestPayload($customer))
        ->assertRedirect(route('pasang-baru.index'))
        ->assertSessionHas('status');

    expect(Customer::withTrashed()->find($customer->id)->trashed())->toBeTrue()
        ->and(InstallationCancellation::count())->toBe(1);
});

test('pembatalan lewat HTTP dengan username salah ditolak', function () {
    $customer = cancelTestScenario($this, $this->cancelUser);

    $this->actingAs($this->cancelUser)
        ->post(route('pasang-baru.cancel', $customer), cancelTestPayload($customer, [
            'confirm_username' => 'salah',
        ]))
        ->assertSessionHasErrors('cancel');

    expect(Customer::withTrashed()->find($customer->id)->trashed())->toBeFalse();
});
