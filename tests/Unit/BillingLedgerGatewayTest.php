<?php

use App\Models\BillingAllocation;
use App\Models\BillingBalanceEntry;
use App\Models\BillingReceipt;
use App\Models\User;
use App\Services\BillingLedger;
use App\Services\InvoicePeriod;
use App\Services\ReceiptText;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\BillingLedgerTestCase;

uses(BillingLedgerTestCase::class);

beforeEach(function () {
    $this->ledgerCustomer = $this->ledgerCustomer();

    $this->gateway = fn (int $amount, array $extra = [], string $kind = 'payment') => app(BillingLedger::class)->receiveGateway(
        $this->ledgerCustomer->id,
        array_replace([
            'request_key' => (string) Str::uuid(),
            'amount' => $amount,
            'paid_on' => InvoicePeriod::today()->format('Y-m-d'),
            'method' => 'qris',
            'reference' => 'T0001000000000000006',
        ], $extra),
        $kind
    );
});

test('pembayaran gateway melunasi invoice dan dicatat sebagai Tripay', function () {
    $invoice = $this->ledgerInvoice($this->ledgerCustomer);

    $receipt = ($this->gateway)(150000);

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->fresh()->paid_amount)->toBe(150000)
        ->and($receipt->recorded_by)->toBeNull()
        ->and($receipt->recorded_by_name)->toBe('Tripay')
        ->and($receipt->method)->toBe('qris')
        ->and($receipt->reference)->toBe('T0001000000000000006')
        ->and($receipt->receipt_snapshot['version'])->toBe(1);
});

test('pembayaran gateway sebagian mengalokasikan ke invoice tertua', function () {
    $older = $this->ledgerInvoice($this->ledgerCustomer, 100000, 1);
    $newer = $this->ledgerInvoice($this->ledgerCustomer, 100000);

    ($this->gateway)(130000);

    expect($older->fresh()->paid_amount)->toBe(100000)
        ->and($older->fresh()->status)->toBe('paid')
        ->and($newer->fresh()->paid_amount)->toBe(30000)
        ->and($newer->fresh()->status)->toBe('partial');
});

test('kelebihan pembayaran gateway menjadi saldo titip', function () {
    $this->ledgerInvoice($this->ledgerCustomer);

    $receipt = ($this->gateway)(200000);

    expect(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(50000)
        ->and($receipt->receipt_snapshot['credit_added'])->toBe(50000);
});

test('titip saldo gateway tidak melunasi tunggakan', function () {
    $invoice = $this->ledgerInvoice($this->ledgerCustomer);

    $receipt = ($this->gateway)(100000, [], 'deposit');

    expect($receipt->kind)->toBe('deposit')
        ->and($invoice->fresh()->paid_amount)->toBe(0)
        ->and(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(100000)
        ->and(BillingAllocation::count())->toBe(0);
});

test('pembayaran gateway tanpa invoice terbuka tetap dicatat sebagai saldo', function () {
    $receipt = ($this->gateway)(75000);

    expect($receipt->status)->toBe('active')
        ->and(app(BillingLedger::class)->balance($this->ledgerCustomer->id))->toBe(75000)
        ->and(BillingAllocation::count())->toBe(0)
        ->and(BillingBalanceEntry::count())->toBe(1);
});

test('pilihan invoice yang sudah tidak valid diabaikan oleh gateway', function () {
    $own = $this->ledgerInvoice($this->ledgerCustomer);
    $other = $this->ledgerInvoice($this->ledgerCustomer());

    ($this->gateway)(50000, ['priority_ids' => [$other->id]]);

    expect($own->fresh()->paid_amount)->toBe(50000)
        ->and($other->fresh()->paid_amount)->toBe(0);
});

test('request key gateway yang sama tidak dicatat dua kali', function () {
    $invoice = $this->ledgerInvoice($this->ledgerCustomer);
    $key = (string) Str::uuid();

    ($this->gateway)(50000, ['request_key' => $key]);

    expect(fn () => ($this->gateway)(50000, ['request_key' => $key]))
        ->toThrow(ValidationException::class);

    expect(BillingReceipt::count())->toBe(1)
        ->and($invoice->fresh()->paid_amount)->toBe(50000);
});

test('gateway menolak metode manual dan referensi kosong', function () {
    $this->ledgerInvoice($this->ledgerCustomer);

    expect(fn () => ($this->gateway)(50000, ['method' => 'cash']))
        ->toThrow(ValidationException::class);

    expect(fn () => ($this->gateway)(50000, ['reference' => '']))
        ->toThrow(ValidationException::class);

    expect(BillingReceipt::count())->toBe(0);
});

test('nota pembayaran gateway memakai label QRIS dan dicatat oleh Tripay', function () {
    $this->ledgerInvoice($this->ledgerCustomer);

    $receipt = ($this->gateway)(150000);
    $nota = ReceiptText::build($receipt->fresh(), null);

    expect($nota['text'])->toContain('Metode: QRIS')
        ->and($nota['text'])->toContain('Dicatat oleh: Tripay');
});

test('nota minimarket memakai label Minimarket', function () {
    $this->ledgerInvoice($this->ledgerCustomer);

    $receipt = ($this->gateway)(150000, ['method' => 'minimarket']);
    $nota = ReceiptText::build($receipt->fresh(), null);

    expect($nota['text'])->toContain('Metode: Minimarket');
});

test('pembayaran manual tetap menolak saat tidak ada invoice terbuka', function () {
    $user = User::factory()->createQuietly();

    expect(fn () => $this->ledgerPayment($this->ledgerCustomer, $user, 50000))
        ->toThrow(ValidationException::class);

    expect(BillingReceipt::count())->toBe(0);
});

test('nota pembayaran manual tetap berlabel Tunai dan Transfer bank', function () {
    $user = User::factory()->createQuietly();
    $this->ledgerInvoice($this->ledgerCustomer);

    $cash = $this->ledgerPayment($this->ledgerCustomer, $user, 50000);
    $transfer = $this->ledgerPayment(
        $this->ledgerCustomer, $user, 50000, ['method' => 'transfer']
    );

    expect(ReceiptText::build($cash->fresh(), null)['text'])->toContain('Metode: Tunai')
        ->and(ReceiptText::build($transfer->fresh(), null)['text'])->toContain('Metode: Transfer bank');
});
