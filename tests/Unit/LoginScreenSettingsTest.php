<?php

use App\Models\BillingSetting;
use App\Models\User;
use App\Services\LoginScreen;
use Illuminate\Support\Facades\DB;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function loginScreenPayload(array $extra = []): array
{
    return array_replace([
        'login_headline' => '{nama} *Billing* cepat',
        'login_tagline' => 'Tagihan Warga Net',
        'login_points' => "Poin A\nPoin B",
        'login_form_title' => 'Masuk {nama}',
        'login_message' => 'Silakan masuk ke {slug}.',
        'login_accent' => 'amber',
    ], $extra);
}

beforeEach(function () {
    $this->lsSuper = User::factory()->createQuietly(['role' => 'super_admin']);
});

test('bawaan dipakai bila belum ada pengaturan', function () {
    $screen = LoginScreen::forLogin();

    expect($screen['tagline'])->toBe('Billing PPPoE & Tagihan Pelanggan')
        ->and($screen['points'])->toBe(LoginScreen::defaults()['points'])
        ->and($screen['form_title'])->toBe('Masuk ke akun')
        ->and($screen['accent'])->toBe('teal');
});

test('super admin menyimpan tampilan login dan penanda terganti', function () {
    DB::table('billing_settings')->where('id', 1)->update(['business_name' => 'Net Warga']);

    $this->actingAs($this->lsSuper)
        ->put(route('billing-settings.login-screen'), loginScreenPayload())
        ->assertSessionHasNoErrors();

    $screen = LoginScreen::forLogin();

    expect($screen['headline_html'])->toBe('Net Warga <b>Billing</b> cepat')
        ->and($screen['tagline'])->toBe('Tagihan Warga Net')
        ->and($screen['points'])->toBe(['Poin A', 'Poin B'])
        ->and($screen['form_title'])->toBe('Masuk Net Warga')
        ->and($screen['message'])->toBe('Silakan masuk ke net-warga.')
        ->and($screen['accent'])->toBe('amber');
});

test('halaman login menampilkan teks yang disimpan', function () {
    DB::table('billing_settings')->where('id', 1)->update(['login_screen' => json_encode([
        'tagline' => 'Tagihan Warga Net',
        'form_title' => 'Masuk Warga',
        'points' => ['Poin satu'],
        'accent' => 'amber',
    ])]);

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Tagihan Warga Net')
        ->assertSee('Masuk Warga')
        ->assertSee('Poin satu')
        ->assertSee('--ui-accent:#fcd34d', false);
});

test('kembalikan bawaan menghapus pengaturan', function () {
    $this->actingAs($this->lsSuper)->put(route('billing-settings.login-screen'), loginScreenPayload());
    expect(BillingSetting::current()->getAttribute('login_screen'))->not->toBeNull();

    $this->actingAs($this->lsSuper)
        ->put(route('billing-settings.login-screen'), ['reset' => '1'])
        ->assertSessionHasNoErrors();

    expect(BillingSetting::current()->getAttribute('login_screen'))->toBeNull()
        ->and(LoginScreen::forLogin()['tagline'])->toBe('Billing PPPoE & Tagihan Pelanggan');
});

test('masukan tidak valid ditolak', function () {
    $cases = [
        ['login_accent' => 'ungu'],
        ['login_tagline' => "dua\nbaris"],
        ['login_form_title' => '{tidak_ada} judul'],
        ['login_headline' => ''],
        ['login_points' => "a\nb\nc\nd\ne"],
        ['login_points' => str_repeat('x', 61)],
        ['login_points' => "\n \n"],
    ];

    foreach ($cases as $override) {
        $this->actingAs($this->lsSuper)
            ->put(route('billing-settings.login-screen'), loginScreenPayload($override))
            ->assertSessionHasErrors();
    }

    expect(BillingSetting::current()->getAttribute('login_screen'))->toBeNull();
});

test('admin biasa tidak boleh mengubah tampilan login', function () {
    $admin = User::factory()->createQuietly(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('billing-settings.login-screen'), loginScreenPayload())
        ->assertForbidden();
});

test('menu tampilan login muncul di halaman pengaturan', function () {
    $this->actingAs($this->lsSuper)
        ->get(route('billing-settings.index'))
        ->assertOk()
        ->assertSee('Tampilan login')
        ->assertSee('Kembalikan bawaan');
});
