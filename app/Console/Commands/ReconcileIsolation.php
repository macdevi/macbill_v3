<?php

namespace App\Console\Commands;

use App\Models\CustomerNetworkAction;
use App\Services\CustomerIsolation;
use App\Services\CustomerIsolationReconciler;
use Illuminate\Console\Command;

class ReconcileIsolation extends Command
{
    protected $signature = 'isolation:reconcile {--minutes=5 : Umur minimal aksi uncertain}';

    protected $description = 'Periksa aksi isolir yang hasilnya belum pasti dan samakan dengan MikroTik';

    public function handle(CustomerIsolationReconciler $reconciler): int
    {
        if (! CustomerIsolation::available()) {
            $this->warn('Fitur isolir belum aktif.');

            return self::SUCCESS;
        }

        $ids = CustomerNetworkAction::where('status', 'uncertain')
            ->whereNotNull('open_customer_id')
            ->where('updated_at', '<', now()->subMinutes(max(1, (int) $this->option('minutes'))))
            ->orderBy('id')
            ->limit(50)
            ->pluck('id');

        foreach ($ids as $id) {
            $outcome = $reconciler->reconcile((int) $id);
            $this->line("#{$id}: {$outcome['result']} - {$outcome['message']}");
        }

        $this->info('Selesai: '.$ids->count().' tindakan diperiksa.');

        return self::SUCCESS;
    }
}
