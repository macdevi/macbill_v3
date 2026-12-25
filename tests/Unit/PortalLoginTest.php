<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function portalCustomer($test, string $password = 'rahasia-123', string $status = 'active'): Customer
{
    $customer = $test->ledgerCustomer();

    DB::table('customers')->where('id', $customer->id)->update([
        'pppoe_password' => Crypt::encryptString($password),
        'service_status' => $status,
    ]);

    return Customer::withTrashed()->findOrFail($customer->id);
}

function portalSession(Customer $customer, ?int $lastActivity = null): array
{
    return [
        'portal_customer_id' => $customer->id,
        'portal_last_activity' => $lastActivity ?? time(),
    ];
}

test('pelanggan masuk dengan kode pelanggan dan password PPPoE', function () {
    $customer = portalCustomer($this);

    $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'rahasia-123'])
        ->assertRedirect(route('portal.home'))
        ->assertSessionHas('portal_customer_id', $customer->id);

    $this->assertGuest();
});

test('kode pelanggan huruf kecil juga diterima', function () {
    $customer = portalCustomer($this);

    $this->post(route('login.store'), ['login' => strtolower($customer->code), 'password' => 'rahasia-123'])
        ->assertRedirect(route('portal.home'));
});

test('password salah ditolak tanpa membuat sesi portal', function () {
    $customer = portalCustomer($this);

    $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'salah'])
        ->assertSessionHasErrors('login')
        ->assertSessionMissing('portal_customer_id');
});

test('kode pelanggan yang tidak ada ditolak dengan pesan umum', function () {
    $this->post(route('login.store'), ['login' => 'PLG-999999', 'password' => 'apa-saja'])
        ->assertSessionHasErrors(['login' => 'Kode pelanggan atau password salah.'])
        ->assertSessionMissing('portal_customer_id');
});

test('pelanggan stopped atau pending tidak boleh masuk', function () {
    foreach (['stopped', 'pending'] as $status) {
        $customer = portalCustomer($this, 'rahasia-123', $status);

        $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'rahasia-123'])
            ->assertSessionHasErrors('login')
            ->assertSessionMissing('portal_customer_id');
    }
});

test('pelanggan yang sudah dihapus tidak boleh masuk', function () {
    $customer = portalCustomer($this);

    DB::table('customers')->where('id', $customer->id)->update(['deleted_at' => now()]);

    $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'rahasia-123'])
        ->assertSessionHasErrors('login')
        ->assertSessionMissing('portal_customer_id');
});

test('pelanggan tanpa password PPPoE tidak bisa masuk', function () {
    $customer = $this->ledgerCustomer();

    $this->post(route('login.store'), ['login' => $customer->code, 'password' => ''])
        ->assertSessionHasErrors('login')
        ->assertSessionMissing('portal_customer_id');
});

test('percobaan salah berulang dikunci sementara', function () {
    $customer = portalCustomer($this);

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'salah']);
    }

    // Limiter 'login' milik Fortify (5 per menit) bisa memblokir lebih dulu dengan 429,
    // atau limiter portal menolak dengan pesan. Keduanya sah: yang penting tidak masuk.
    $response = $this->post(route('login.store'), ['login' => $customer->code, 'password' => 'rahasia-123']);

    $response->assertSessionMissing('portal_customer_id');

    expect($response->getStatusCode())->toBeIn([302, 429]);

    if ($response->getStatusCode() === 302) {
        $response->assertSessionHasErrors('login');
    }
});

test('login admin dengan username tetap berjalan dan tidak membuat sesi portal', function () {
    $user = User::factory()->createQuietly();
    DB::table('users')->where('id', $user->id)->update(['username' => 'adminuji']);

    $this->post(route('login.store'), ['login' => 'adminuji', 'password' => 'password']);

    $this->assertAuthenticated();
    $this->assertNull(session('portal_customer_id'));
});

test('halaman login menyebut kode pelanggan', function () {
    $this->get(route('login'))->assertOk()->assertSee('kode pelanggan');
});

test('tamu diarahkan ke login saat membuka portal', function () {
    $this->get(route('portal.home'))->assertRedirect(route('login'));
});

test('admin yang sedang login tidak otomatis masuk portal', function () {
    $user = User::factory()->createQuietly();

    $this->actingAs($user)->get(route('portal.home'))->assertRedirect(route('login'));
});

test('portal menampilkan ringkasan milik pelanggan yang login', function () {
    $customer = portalCustomer($this);
    $this->ledgerInvoice($customer, 150000);

    $this->withSession(portalSession($customer))
        ->get(route('portal.home'))
        ->assertOk()
        ->assertSee($customer->code)
        ->assertSee('Rp150.000');
});

test('portal tidak menampilkan data pelanggan lain', function () {
    $customer = portalCustomer($this);
    $this->ledgerInvoice($customer, 150000);

    $other = portalCustomer($this);
    DB::table('customers')->where('id', $other->id)->update(['name' => 'Pelanggan Lain Rahasia']);
    $this->ledgerInvoice($other, 999000);

    $this->withSession(portalSession($customer))
        ->get(route('portal.home'))
        ->assertOk()
        ->assertDontSee('Rp999.000')
        ->assertDontSee('Pelanggan Lain Rahasia');
});

test('sesi portal berhenti saat layanan pelanggan dihentikan', function () {
    $customer = portalCustomer($this);

    DB::table('customers')->where('id', $customer->id)->update(['service_status' => 'stopped']);

    $this->withSession(portalSession($customer))
        ->get(route('portal.home'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing('portal_customer_id');
});

test('sesi portal yang menganggur terlalu lama ditolak', function () {
    $customer = portalCustomer($this);

    $this->withSession(portalSession($customer, time() - 1801))
        ->get(route('portal.home'))
        ->assertRedirect(route('login'));
});

test('keluar menghapus sesi portal', function () {
    $customer = portalCustomer($this);

    $this->withSession(portalSession($customer))
        ->post(route('portal.logout'))
        ->assertRedirect(route('login'))
        ->assertSessionMissing('portal_customer_id');
});
