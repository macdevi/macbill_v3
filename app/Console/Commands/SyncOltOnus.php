<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Services\OltOnuSynchronizer;
use Illuminate\Console\Command;

class SyncOltOnus extends Command
{
    protected $signature = 'olt:sync {--force : Abaikan jeda minimum antar pembacaan}';

    protected $description = 'Sinkronkan ONU semua OLT yang sudah punya pembaca ONU';

    public function handle(OltOnuSynchronizer $synchronizer): int
    {
        $failed = 0;

        $olts = Olt::query()
            ->whereIn('vendor', Olt::ONU_VENDORS)
            ->orderBy('id')
            ->get();

        foreach ($olts as $olt) {
            $result = $synchronizer->sync($olt, (bool) $this->option('force'));

            $this->line($olt->name.': '.$result['message']);

            if (! $result['ok']) {
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
