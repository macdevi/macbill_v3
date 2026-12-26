<?php

namespace App\Console\Commands;

use App\Models\CustomerRequest;
use App\Services\CustomerPackageSwitch;
use App\Services\InvoicePeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApplyPackageChanges extends Command
{
    protected $signature = 'billing:apply-package-changes';

    protected $description = 'Terapkan perubahan paket pelanggan yang sudah disetujui (profil router dan paket billing) pada tanggal berlakunya';

    public function handle(CustomerPackageSwitch $switch): int
    {
        $today = InvoicePeriod::today();
        $reconciled = $switch->reconcile();
        $counts = ['done' => 0, 'cancelled' => 0, 'failed' => 0, 'uncertain' => 0];

        $due = CustomerRequest::query()
            ->where('type', 'package_change')
            ->where('status', 'approved')
            ->whereDate('effective_from', '<=', $today->toDateString())
            ->orderBy('id')
            ->get();

        foreach ($due as $item) {
            try {
                $result = $switch->apply((int) $item->id);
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
            'Selesai: %d diterapkan, %d dibatalkan, %d gagal, %d belum pasti. Rekonsiliasi: %d disamakan, %d dilepas, %d belum jelas.',
            $counts['done'], $counts['cancelled'], $counts['failed'], $counts['uncertain'],
            $reconciled['applied'], $reconciled['released'], $reconciled['unknown']
        ));

        return ($counts['failed'] > 0 || $counts['uncertain'] > 0 || $reconciled['unknown'] > 0)
            ? self::FAILURE
            : self::SUCCESS;
    }
}
