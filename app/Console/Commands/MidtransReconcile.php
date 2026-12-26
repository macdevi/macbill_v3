<?php

namespace App\Console\Commands;

use App\Services\Midtrans\MidtransClient;
use App\Services\MidtransPayments;
use Illuminate\Console\Command;

class MidtransReconcile extends Command
{
    protected $signature = 'midtrans:reconcile';

    protected $description = 'Periksa pembayaran Midtrans yang masih pending dan sinkronkan ke ledger';

    public function handle(MidtransPayments $payments, MidtransClient $client): int
    {
        if (! $client->configured()) {
            $this->info('Midtrans belum dikonfigurasi.');

            return self::SUCCESS;
        }

        $this->info('Diproses: '.$payments->reconcile());

        return self::SUCCESS;
    }
}
