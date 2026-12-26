<?php

use App\Models\BillingSetting;
use App\Services\Midtrans\MidtransClient;
use App\Services\MidtransPayments;
use App\Services\PaymentGateway;
use App\Services\PaymentSettings;
use App\Services\TripayPayments;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

test('tanpa pengaturan tersimpan nilai diambil dari config', function () {
    config()->set('payments.gateway', 'midtrans');
    config()->set('midtrans.mode', 'production');
    config()->set('midtrans.server_key', 'Mid-server-env');

    expect(PaymentSettings::gateway())->toBe('midtrans')
        ->and(PaymentSettings::midtransMode())->toBe('production')
        ->and(PaymentSettings::midtransServerKey())->toBe('Mid-server-env');
});

test('pengaturan tersimpan menimpa config dan kunci terenkripsi di database', function () {
    config()->set('payments.gateway', 'tripay');
    config()->set('midtrans.server_key', 'Mid-server-env');

    BillingSetting::current()->forceFill([
        'payment_gateway' => 'midtrans',
        'midtrans_mode' => 'sandbox',
        'midtrans_server_key' => 'SB-Mid-server-db',
    ])->save();

    expect(PaymentSettings::gateway())->toBe('midtrans')
        ->and(PaymentSettings::midtransMode())->toBe('sandbox')
        ->and(PaymentSettings::midtransServerKey())->toBe('SB-Mid-server-db');

    $raw = (string) DB::table('billing_settings')->where('id', 1)->value('midtrans_server_key');

    expect($raw)->not->toBe('')->and($raw)->not->toContain('SB-Mid-server-db');
});

test('nilai gateway atau mode tidak dikenal diabaikan', function () {
    config()->set('payments.gateway', 'tripay');

    DB::table('billing_settings')->where('id', 1)->update([
        'payment_gateway' => 'lainnya',
        'midtrans_mode' => 'staging',
    ]);

    expect(PaymentSettings::gateway())->toBe('tripay')
        ->and(PaymentSettings::midtransMode())->toBe('sandbox');
});

test('PaymentGateway memilih layanan dari pengaturan tersimpan', function () {
    config()->set('payments.gateway', 'tripay');
    expect(PaymentGateway::service())->toBeInstanceOf(TripayPayments::class)
        ->and(PaymentGateway::service())->not->toBeInstanceOf(MidtransPayments::class);

    BillingSetting::current()->forceFill(['payment_gateway' => 'midtrans'])->save();

    expect(PaymentGateway::service())->toBeInstanceOf(MidtransPayments::class);
});

test('klien Midtrans memakai server key dan mode dari pengaturan', function () {
    Http::fake(['*' => Http::response(['status_code' => '201'])]);

    BillingSetting::current()->forceFill([
        'midtrans_mode' => 'sandbox',
        'midtrans_server_key' => 'SB-Mid-server-db',
    ])->save();

    app(MidtransClient::class)->charge(['payment_type' => 'qris']);

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-db:'))
        && str_contains($request->url(), 'api.sandbox.midtrans.com'));
});

test('tes koneksi menerima 404 dan menolak 401', function () {
    BillingSetting::current()->forceFill(['midtrans_server_key' => 'SB-Mid-server-db'])->save();

    Http::fake(['*' => Http::sequence()
        ->push(['status_code' => '404'])
        ->push(['status_code' => '401']),
    ]);

    expect(app(MidtransClient::class)->checkCredentials()['ok'])->toBeTrue()
        ->and(app(MidtransClient::class)->checkCredentials()['ok'])->toBeFalse();
});
