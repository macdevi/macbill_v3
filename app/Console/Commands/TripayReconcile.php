<?php

namespace App\Console\Commands;

use App\Services\Tripay\TripayClient;
use App\Services\TripayPayments;
use Illuminate\Console\Command;

class TripayReconcile extends Command
{
    protected $signature = 'tripay:reconcile';

    protected $description = 'Periksa pembayaran Tripay yang masih pending dan sinkronkan ke ledger';

    public function handle(TripayPayments $payments, TripayClient $client): int
    {
        if (! $client->configured()) {
            $this->info('Tripay belum dikonfigurasi.');

            return self::SUCCESS;
        }

        $this->info('Diproses: '.$payments->reconcile());

        return self::SUCCESS;
    }
}
