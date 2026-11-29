<?php

namespace App\Services;

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

class InstallationLedger
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function record(Customer $customer, User $user, array $data): ?BillingReceipt
    {
        $fee = (int) ($data['install_fee'] ?? 0);
        $cost = (int) ($data['install_cost'] ?? 0);

        if ($fee <= 0 && $cost <= 0) {
            return null;
        }

        if (DB::connection()->transactionLevel() < 1) {
            throw new \LogicException('Pencatatan pemasangan harus berada dalam transaksi.');
        }

        $key = (string) $data['request_key'];
        $method = ($data['install_method'] ?? 'cash') === 'transfer' ? 'transfer' : 'cash';
        $today = InvoicePeriod::today()->format('Y-m-d');
        $actorName = mb_substr($user->name, 0, 255);
        $receipt = null;

        if ($fee > 0) {
            if (BillingReceipt::where('request_key', $key)->exists()) {
                throw ValidationException::withMessages([
                    'install_fee' => 'Permintaan ini sudah diproses. Periksa riwayat sebelum mencatat lagi.',
                ]);
            }

            $receipt = BillingReceipt::create([
                'request_key' => $key,
                'customer_id' => $customer->id,
                'kind' => 'installation',
                'amount' => $fee,
                'method' => $method,
                'paid_on' => $today,
                'reference' => filled($data['install_reference'] ?? null)
                    ? trim((string) $data['install_reference']) : null,
                'status' => 'active',
                'recorded_by' => $user->id,
                'recorded_by_name' => $actorName,
            ]);

            $receipt->setRelation('customer', $customer);
            $customer->loadMissing('package');

            $receipt->forceFill([
                'receipt_snapshot' => ReceiptSnapshot::captureInstallation(
                    $receipt,
                    (string) data_get($customer, 'package.name', '')
                ),
            ])->save();
        }

        if ($cost > 0) {
            $description = 'Modal pemasangan baru: '.$customer->name;
            $note = trim((string) ($data['install_cost_note'] ?? ''));

            if ($note !== '') {
                $description .= ' - '.$note;
            }

            if ($receipt) {
                $description .= ' (NOTA-'.str_pad((string) $receipt->id, 8, '0', STR_PAD_LEFT).')';
            }

            Expense::create([
                'request_key' => Uuid::uuid5(Uuid::NAMESPACE_OID, $key.':modal')->toString(),
                'spent_on' => $today,
                'category' => 'perangkat',
                'amount' => $cost,
                'method' => $method,
                'description' => mb_substr($description, 0, 500),
                'status' => 'active',
                'wilayah_id' => $customer->wilayah_id,
                'recorded_by' => $user->id,
                'recorded_by_name' => $actorName,
            ]);
        }

        return $receipt;
    }
}
