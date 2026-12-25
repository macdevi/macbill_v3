<?php

namespace App\Console\Commands;

use App\Models\Olt;
use App\Services\OnuAutoLinker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class LinkOltOnus extends Command
{
    protected $signature = 'olt:link {--limit=20 : Batas tautan baru per putaran}';

    protected $description = 'Tautkan ONU ke pelanggan secara otomatis (hanya cocok tepat)';

    public function handle(OnuAutoLinker $linker): int
    {
        $remaining = max(1, (int) $this->option('limit'));
        $read = $linker->readSessions();

        if ($read['routers'] === 0) {
            $this->line('Belum ada router MikroTik terdaftar.');

            return self::SUCCESS;
        }

        if ($read['failed'] !== []) {
            $message = 'Router belum terbaca: '.implode(', ', $read['failed']).'. Penautan dibatalkan.';
            Log::warning($message);
            $this->error($message);

            return self::FAILURE;
        }

        if ($read['sessions'] === []) {
            $this->line('Tidak ada sesi PPPoE terbaca, penautan dilewati.');

            return self::SUCCESS;
        }

        $failed = 0;

        $olts = Olt::query()->whereIn('vendor', Olt::ONU_VENDORS)->orderBy('id')->get();

        foreach ($olts as $olt) {
            if ($remaining <= 0) {
                $this->line($olt->name.': ditahan, batas putaran tercapai.');

                continue;
            }

            $result = $linker->run($olt, $read['sessions'], $remaining);
            $remaining -= $result['linked'] + $result['moved'];

            $this->line(sprintf(
                '%s: %d ditautkan, %d dipindah, %d ditahan.%s',
                $olt->name,
                $result['linked'],
                $result['moved'],
                $result['held'],
                $result['error'] === null ? '' : ' '.$result['error'],
            ));

            if ($result['error'] !== null) {
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
