<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\InternetPackage;
use App\Services\CustomerPackageChange;
use App\Services\InvoicePeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class ApplyPackageChanges extends Command
{
    protected $signature = 'billing:apply-package-changes';

    protected $description = 'Terapkan perubahan paket pelanggan yang sudah disetujui dan sudah jatuh pada tanggal berlakunya';

    public function handle(): int
    {
        $today = InvoicePeriod::today();
        $counts = ['done' => 0, 'cancelled' => 0, 'failed' => 0];

        $due = CustomerRequest::query()
            ->where('type', 'package_change')
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $today->toDateString())
            ->orderBy('id')
            ->get();

        foreach ($due as $item) {
            try {
                $result = $this->apply((int) $item->id);
            } catch (Throwable $e) {
                Log::error('Gagal menerapkan perubahan paket', [
                    'request_id' => $item->id,
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ]);
                $counts['failed']++;

                continue;
            }

            if ($result !== null) {
                $counts[$result]++;
            }
        }

        $this->info(sprintf(
            'Selesai: %d diterapkan, %d dibatalkan, %d gagal.',
            $counts['done'], $counts['cancelled'], $counts['failed']
        ));

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function apply(int $id): ?string
    {
        return DB::transaction(function () use ($id): ?string {
            $item = CustomerRequest::whereKey($id)->lockForUpdate()->first();

            if ($item === null || $item->status !== 'approved') {
                return null;
            }

            $customer = Customer::query()->whereKey($item->customer_id)->lockForUpdate()->first();
            $package = InternetPackage::find($item->requested_package_id);

            if ($customer === null || $package === null) {
                $item->update(['status' => 'cancelled', 'handled_at' => now()]);

                return 'cancelled';
            }

            if ((int) $customer->internet_package_id !== (int) $item->current_package_id) {
                $item->update(['status' => 'cancelled', 'handled_at' => now()]);

                return 'cancelled';
            }

            $error = CustomerPackageChange::validate($customer, $package);

            if ($error !== null) {
                Log::warning('Perubahan paket belum dapat diterapkan', ['request_id' => $item->id, 'reason' => $error]);

                return 'failed';
            }

            try {
                $customer->internet_package_id = $package->id;
                $customer->save();
            } catch (ValidationException $e) {
                Log::warning('Perubahan paket ditunda', ['request_id' => $item->id, 'errors' => $e->errors()]);

                return 'failed';
            }

            $item->update(['status' => 'done', 'handled_at' => now()]);

            return 'done';
        });
    }
}
