<?php

namespace App\Services;

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\InstallationCancellation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class InstallationCancellationService
{
    public const WINDOW_DAYS = 7;

    public function __construct(private CustomerRemoval $removal) {}

    /**
     * @return array<string, mixed>|null
     */
    private function row(?object $row): ?array
    {
        return $row === null ? null : (array) $row;
    }

    /**
     * @return array{eligible: bool, reason: string|null, router: bool, receipt: array<string, mixed>|null, expense: array<string, mixed>|null, days_left: int}
     */
    public function inspect(Customer $customer): array
    {
        $deny = fn (string $reason): array => [
            'eligible' => false,
            'reason' => $reason,
            'router' => false,
            'receipt' => null,
            'expense' => null,
            'days_left' => 0,
        ];

        if ($customer->created_at === null) {
            return $deny('Tanggal pendaftaran pelanggan tidak diketahui.');
        }

        $registered = CarbonImmutable::instance($customer->created_at)
            ->setTimezone(InvoicePeriod::TZ)->startOfDay();
        $daysLeft = (int) InvoicePeriod::today()->startOfDay()
            ->diffInDays($registered->addDays(self::WINDOW_DAYS), false);

        if ($daysLeft < 0) {
            return $deny(
                'Batas pembatalan '.self::WINDOW_DAYS.' hari sejak pendaftaran sudah lewat. '
                .'Gunakan hapus pelanggan biasa dan koreksi keuangan secara manual.'
            );
        }

        $provision = $this->row(DB::table('customer_network_actions')
            ->where('customer_id', $customer->id)
            ->where('kind', 'provision')
            ->orderByDesc('id')->first());

        if ($provision === null) {
            return $deny('Pelanggan ini tidak dibuat lewat Pasang Baru.');
        }

        if (! in_array($provision['status'], ['succeeded', 'rejected'], true)) {
            return $deny('Hasil aktivasi di router belum pasti. Periksa router terlebih dahulu.');
        }

        if (DB::table('installation_cancellations')->where('customer_id', $customer->id)->exists()) {
            return $deny('Pemasangan ini sudah dibatalkan.');
        }

        if (
            DB::table('invoices')->where('customer_id', $customer->id)
                ->where('status', '!=', 'void')->exists()
        ) {
            return $deny('Pelanggan ini sudah punya tagihan. Batalkan tagihannya lebih dulu.');
        }

        if (
            DB::table('billing_receipts')->where('customer_id', $customer->id)
                ->where('status', 'active')->where('kind', '!=', 'installation')->exists()
        ) {
            return $deny('Pelanggan ini sudah punya pembayaran lain. Selesaikan pembayarannya lebih dulu.');
        }

        $receipt = $this->row(DB::table('billing_receipts')
            ->where('customer_id', $customer->id)
            ->where('kind', 'installation')->where('status', 'active')
            ->orderByDesc('id')->first());

        $expense = null;

        if ($receipt !== null) {
            $expense = $this->row(DB::table('expenses')
                ->where(
                    'request_key',
                    Uuid::uuid5(Uuid::NAMESPACE_OID, $receipt['request_key'].':modal')->toString()
                )
                ->where('status', 'active')->first());
        }

        return [
            'eligible' => true,
            'reason' => null,
            'router' => $provision['status'] === 'succeeded',
            'receipt' => $receipt,
            'expense' => $expense,
            'days_left' => $daysLeft,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function cancel(Customer $customer, User $actor, array $data): string
    {
        $info = $this->inspect($customer);

        if (! $info['eligible']) {
            throw ValidationException::withMessages(['cancel' => (string) $info['reason']]);
        }

        $username = (string) $customer->pppoe_username;

        if (
            $username === ''
            || ! hash_equals($username, (string) ($data['confirm_username'] ?? ''))
        ) {
            throw ValidationException::withMessages([
                'cancel' => 'Tidak dibatalkan: username konfirmasi tidak cocok.',
            ]);
        }

        $receipt = $info['receipt'];
        $expense = $info['expense'];
        $refund = (int) $data['refund_amount'];
        $device = (int) $data['device_value'];

        if ($refund > (int) ($receipt['amount'] ?? 0)) {
            throw ValidationException::withMessages([
                'cancel' => 'Uang yang dikembalikan melebihi nilai nota pemasangan.',
            ]);
        }

        if ($device > (int) ($expense['amount'] ?? 0)) {
            throw ValidationException::withMessages([
                'cancel' => 'Nilai perangkat yang kembali melebihi modal yang dicatat.',
            ]);
        }

        $key = (string) $data['request_key'];
        $reason = trim((string) $data['reason']);
        $mode = $info['router'] ? 'billing_router' : 'billing';

        $record = function (Customer $locked) use (
            $actor, $key, $reason, $mode, $receipt, $expense, $refund, $device
        ): void {
            $today = InvoicePeriod::today()->format('Y-m-d');
            $actorName = mb_substr($actor->name, 0, 255);
            $nota = $receipt !== null
                ? 'NOTA-'.str_pad((string) $receipt['id'], 8, '0', STR_PAD_LEFT)
                : '';
            $refundId = null;
            $deviceId = null;

            if ($refund > 0 && $receipt !== null) {
                $refundId = Expense::create([
                    'request_key' => Uuid::uuid5(Uuid::NAMESPACE_OID, $key.':refund')->toString(),
                    'spent_on' => $today,
                    'category' => 'pembatalan',
                    'amount' => $refund,
                    'method' => (string) $receipt['method'],
                    'description' => mb_substr(
                        'Pembatalan pemasangan: pengembalian biaya '.$locked->name.' ('.$nota.')',
                        0,
                        500
                    ),
                    'status' => 'active',
                    'wilayah_id' => $locked->wilayah_id,
                    'recorded_by' => $actor->id,
                    'recorded_by_name' => $actorName,
                ])->id;
            }

            if ($device > 0 && $expense !== null) {
                $deviceId = BillingReceipt::create([
                    'request_key' => Uuid::uuid5(Uuid::NAMESPACE_OID, $key.':device')->toString(),
                    'customer_id' => $locked->id,
                    'kind' => 'install_reversal',
                    'amount' => $device,
                    'method' => (string) $expense['method'],
                    'paid_on' => $today,
                    'reference' => mb_substr('Pembatalan pemasangan '.$nota, 0, 120),
                    'status' => 'active',
                    'recorded_by' => $actor->id,
                    'recorded_by_name' => $actorName,
                ])->id;
            }

            InstallationCancellation::create([
                'request_key' => $key,
                'customer_id' => $locked->id,
                'receipt_id' => $receipt['id'] ?? null,
                'expense_id' => $expense['id'] ?? null,
                'refund_expense_id' => $refundId,
                'device_receipt_id' => $deviceId,
                'refund_amount' => $refund,
                'device_value' => $device,
                'reason' => mb_substr($reason, 0, 1000),
                'mode' => $mode,
                'created_by' => $actor->id,
                'created_by_name' => $actorName,
            ]);
        };

        if ($info['router']) {
            $action = $this->removal->withRouter($customer->id, $actor, $key, $record);

            return (string) $action->status;
        }

        $this->removal->billingOnly($customer->id, $actor, $record);

        return 'succeeded';
    }
}
