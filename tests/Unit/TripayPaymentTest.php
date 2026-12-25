<?php

use App\Models\TripayPayment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

function tripayPaymentRow(int $customerId, array $extra = []): array
{
    return array_replace([
        'request_uuid' => (string) Str::uuid(),
        'customer_id' => $customerId,
        'open_customer_id' => $customerId,
        'kind' => 'payment',
        'amount' => 100000,
        'fee_customer' => 750,
        'total_amount' => 100750,
        'method_code' => 'QRIS2',
        'merchant_ref' => 'TRP-'.Str::upper(Str::random(12)),
        'status' => TripayPayment::PENDING,
    ], $extra);
}

test('satu pelanggan hanya boleh punya satu upaya pembayaran pending', function () {
    $customer = $this->ledgerCustomer();

    TripayPayment::create(tripayPaymentRow($customer->id));

    expect(fn () => TripayPayment::create(tripayPaymentRow($customer->id)))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(TripayPayment::count())->toBe(1);
});

test('upaya yang sudah selesai tidak menghalangi upaya baru', function () {
    $customer = $this->ledgerCustomer();

    TripayPayment::create(tripayPaymentRow($customer->id, [
        'open_customer_id' => null,
        'status' => TripayPayment::EXPIRED,
    ]));
    TripayPayment::create(tripayPaymentRow($customer->id));

    expect(TripayPayment::count())->toBe(2);
});

test('referensi Tripay dan merchant ref harus unik', function () {
    $customer = $this->ledgerCustomer();
    $other = $this->ledgerCustomer();

    TripayPayment::create(tripayPaymentRow($customer->id, [
        'merchant_ref' => 'TRP-SAMA',
        'tripay_reference' => 'T0001',
    ]));

    expect(fn () => TripayPayment::create(tripayPaymentRow($other->id, [
        'merchant_ref' => 'TRP-SAMA',
    ])))->toThrow(UniqueConstraintViolationException::class);

    expect(fn () => TripayPayment::create(tripayPaymentRow($other->id, [
        'tripay_reference' => 'T0001',
    ])))->toThrow(UniqueConstraintViolationException::class);
});

test('konfigurasi channel Tripay sesuai keputusan masa berlaku', function () {
    $channels = config('tripay.channels');

    expect($channels['QRIS2']['expire_minutes'])->toBe(60)
        ->and($channels['ALFAMART']['expire_minutes'])->toBe(360)
        ->and($channels['INDOMARET']['expire_minutes'])->toBe(360)
        ->and($channels['ALFAMIDI']['expire_minutes'])->toBe(360)
        ->and($channels['QRIS2']['method'])->toBe('qris')
        ->and($channels['ALFAMART']['method'])->toBe('minimarket');
});
