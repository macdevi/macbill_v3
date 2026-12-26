<?php

namespace App\Console\Commands;

use App\Services\CustomerUsageMeter;
use Illuminate\Console\Command;

class CollectUsage extends Command
{
    protected $signature = 'usage:collect {--count-current-session : Hitung seluruh penghitung sesi berjalan pada pembacaan pertama}';

    protected $description = 'Hitung pemakaian data pelanggan PPPoE per periode tagihan';

    public function handle(CustomerUsageMeter $meter): int
    {
        $stats = $meter->collect((bool) $this->option('count-current-session'));

        $this->info(sprintf(
            'Router terbaca %d, gagal %d, pelanggan diproses %d.',
            $stats['routers_ok'], $stats['routers_failed'], $stats['customers']
        ));

        return self::SUCCESS;
    }
}
