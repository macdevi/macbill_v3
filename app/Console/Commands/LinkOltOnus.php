<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Services\OnuAutoLinker;
use Illuminate\Console\Command;

class LinkOltOnus extends Command
{
    protected $signature = 'olt:link';

    protected $description = 'Tautkan ONU ke pelanggan otomatis dari sesi PPPoE (butuh OLT_AUTO_LINK=true)';

    public function handle(OnuAutoLinker $linker): int
    {
        if (! config('billing.olt_auto_link')) {
            $this->line('Penautan ONU otomatis nonaktif (OLT_AUTO_LINK=false).');

            return self::SUCCESS;
        }

        $read = $linker->readSessions();

        if ($read['routers'] === 0) {
            $this->line('Belum ada router MikroTik terdaftar.');

            return self::SUCCESS;
        }

        if ($read['failed'] !== []) {
            $this->line('Router belum terbaca: '.implode(', ', $read['failed']).'. Penautan dibatalkan agar tidak salah cocok.');

            return self::FAILURE;
        }

        $failed = 0;
        $olts = Olt::query()
            ->whereIn('vendor', Olt::ONU_VENDORS)
            ->orderBy('id')
            ->get();

        foreach ($olts as $olt) {
            $result = $linker->run($olt, $read['sessions']);

            $this->line($olt->name.': '.$result['message']);

            if (! $result['ok']) {
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
