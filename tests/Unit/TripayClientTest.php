<?php

use App\Services\Tripay\TripayClient;
use App\Services\Tripay\TripayException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    config()->set('tripay.mode', 'sandbox');
    config()->set('tripay.merchant_code', 'T1234');
    config()->set('tripay.api_key', 'api-key');
    config()->set('tripay.private_key', 'priv-key');
});

test('signature transaksi memakai kode merchant, merchant ref, dan amount', function () {
    $expected = hash_hmac('sha256', 'T1234MB-ABC100000', 'priv-key');

    expect((new TripayClient)->signature('MB-ABC', 100000))->toBe($expected);
});

test('verifikasi callback memeriksa HMAC body mentah', function () {
    $client = new TripayClient;
    $body = '{"status":"PAID"}';
    $sig = hash_hmac('sha256', $body, 'priv-key');

    expect($client->verifyCallback($body, $sig))->toBeTrue()
        ->and($client->verifyCallback($body.' ', $sig))->toBeFalse()
        ->and($client->verifyCallback($body, 'salah'))->toBeFalse()
        ->and($client->verifyCallback($body, null))->toBeFalse()
        ->and($client->verifyCallback($body, ''))->toBeFalse();
});

test('verifikasi callback ditolak jika private key kosong', function () {
    config()->set('tripay.private_key', '');

    $body = '{"status":"PAID"}';

    expect((new TripayClient)->verifyCallback($body, hash_hmac('sha256', $body, 'kunci-lain')))->toBeFalse();
});

test('base url mengikuti mode sandbox atau production', function () {
    $client = new TripayClient;

    expect($client->baseUrl())->toBe('https://tripay.co.id/api-sandbox/');

    config()->set('tripay.mode', 'production');

    expect($client->baseUrl())->toBe('https://tripay.co.id/api/');
});

test('create transaction mengirim bearer token dan signature', function () {
    Http::fake([
        '*/transaction/create' => Http::response([
            'success' => true,
            'data' => ['reference' => 'T0001', 'fee_customer' => 750],
        ]),
    ]);

    $data = (new TripayClient)->createTransaction([
        'method' => 'QRIS2',
        'merchant_ref' => 'MB-ABC',
        'amount' => 100000,
    ]);

    expect($data['reference'])->toBe('T0001');

    Http::assertSent(function (Request $request) {
        return str_contains($request->url(), 'api-sandbox/transaction/create')
            && $request->hasHeader('Authorization', 'Bearer api-key')
            && $request['signature'] === hash_hmac('sha256', 'T1234MB-ABC100000', 'priv-key');
    });
});

test('respons gagal dari Tripay melempar exception', function () {
    Http::fake([
        '*/transaction/create' => Http::response(['success' => false, 'message' => 'Invalid signature'], 400),
    ]);

    expect(fn () => (new TripayClient)->createTransaction([
        'method' => 'QRIS2',
        'merchant_ref' => 'MB-ABC',
        'amount' => 100000,
    ]))->toThrow(TripayException::class);
});

test('tanpa kunci Tripay tidak ada request yang dikirim', function () {
    config()->set('tripay.api_key', '');
    Http::fake();

    expect(fn () => (new TripayClient)->detail('T0001'))->toThrow(TripayException::class);

    Http::assertNothingSent();
});

test('detail transaksi memanggil endpoint detail dengan reference', function () {
    Http::fake([
        '*/transaction/detail*' => Http::response([
            'success' => true,
            'data' => ['reference' => 'T0001', 'status' => 'UNPAID'],
        ]),
    ]);

    $data = (new TripayClient)->detail('T0001');

    expect($data['status'])->toBe('UNPAID');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'transaction/detail')
        && str_contains($request->url(), 'reference=T0001'));
});
