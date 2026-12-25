<?php

namespace App\Services;

use App\Models\ServiceCheck;
use App\Models\ServiceTarget;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

class ServiceStatusSummary
{
    private const CATEGORIES = [
        'sosmed' => 'Sosmed',
        'shop' => 'Online shop',
        'game' => 'Game',
    ];

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $targets = ServiceTarget::query()->where('enabled', true)->orderBy('sort')->orderBy('id')->get();

        $ids = [];
        foreach ($targets as $target) {
            $ids[] = $this->int($target->id);
        }

        $byTarget = [];
        /** @var CarbonInterface|null $lastAt */
        $lastAt = null;
        $recent = ServiceCheck::query()
            ->whereIn('service_target_id', $ids)
            ->where('checked_at', '>=', now()->subHours(2))
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->get();
        foreach ($recent as $check) {
            $byTarget[$this->int($check->service_target_id)][] = [
                'status' => $this->text($check->status),
                'latency' => $check->latency_ms === null ? null : $this->int($check->latency_ms),
            ];
            $at = $check->checked_at;
            if ($at instanceof CarbonInterface && ($lastAt === null || $at->gt($lastAt))) {
                $lastAt = $at;
            }
        }

        $stats = [];
        $rows = ServiceCheck::query()
            ->whereIn('service_target_id', $ids)
            ->where('checked_at', '>=', now()->subDay())
            ->selectRaw('service_target_id, count(*) as total, sum(case when status = ? then 1 else 0 end) as downs', ['down'])
            ->groupBy('service_target_id')
            ->get();
        foreach ($rows as $row) {
            $stats[$this->int($row->service_target_id)] = [$this->int($row->getAttribute('total')), $this->int($row->getAttribute('downs'))];
        }

        $groups = [];
        foreach (self::CATEGORIES as $key => $label) {
            $groups[$key] = ['key' => $key, 'label' => $label, 'total' => 0, 'down' => 0, 'slow' => 0, 'items' => []];
        }

        $known = 0;
        $down = 0;
        $slow = 0;
        $downNames = [];

        foreach ($targets as $target) {
            $id = $this->int($target->id);
            $category = $this->text($target->category);
            if (! isset($groups[$category])) {
                continue;
            }

            $checks = $byTarget[$id] ?? [];
            $state = $this->state($checks[0]['status'] ?? null, $checks[1]['status'] ?? null);

            $history = [];
            foreach (array_slice($checks, 0, 30) as $check) {
                $history[] = $check['status'];
            }

            [$total, $downs] = $stats[$id] ?? [0, 0];
            $latency = null;
            if (isset($checks[0]) && $checks[0]['status'] !== 'down') {
                $latency = $checks[0]['latency'];
            }

            $groups[$category]['total']++;
            if ($state !== 'unknown') {
                $known++;
            }
            if ($state === 'down') {
                $down++;
                $groups[$category]['down']++;
                $downNames[] = $this->text($target->name);
            } elseif ($state === 'slow') {
                $slow++;
                $groups[$category]['slow']++;
            }

            $groups[$category]['items'][] = [
                'name' => $this->text($target->name),
                'icon' => Str::slug($this->text($target->name)),
                'state' => $state,
                'latency_ms' => $latency,
                'uptime' => $total > 0 ? round(($total - $downs) / $total * 100, 1) : null,
                'history' => array_reverse($history),
            ];
        }

        $stale = $lastAt === null || $lastAt->lt(now()->subMinutes(10));

        if ($known === 0 || $stale) {
            $overall = 'unknown';
            $label = 'Belum ada data';
            $diagnosis = 'Belum ada hasil pemeriksaan terbaru. Pastikan scheduler (schedule:run) berjalan.';
        } elseif ($down >= max(3, (int) ceil($known * 0.4))) {
            $overall = 'bad';
            $label = 'Gangguan luas';
            $diagnosis = $down.' dari '.$known.' layanan tidak terjangkau sekaligus. Kemungkinan ada masalah di jaringan atau upstream, bukan di layanannya.';
        } elseif ($down > 0) {
            $overall = 'warn';
            $label = 'Ada gangguan';
            $diagnosis = 'Tidak terjangkau: '.implode(', ', array_slice($downNames, 0, 4)).'. Layanan lain normal, jadi kemungkinan layanan itu sedang bermasalah atau diblokir dari jaringan ini.';
        } elseif ($slow > 0) {
            $overall = 'warn';
            $label = 'Ada yang lambat';
            $diagnosis = $slow.' layanan lambat atau baru gagal sekali. Dipantau lagi pada pemeriksaan berikutnya.';
        } else {
            $overall = 'ok';
            $label = 'Normal';
            $diagnosis = 'Semua layanan dapat diakses dari jaringan ini.';
        }

        return [
            'overall' => $overall,
            'overall_label' => $label,
            'diagnosis' => $diagnosis,
            'checked_at' => $lastAt?->toIso8601String(),
            'groups' => array_values($groups),
        ];
    }

    private function state(?string $latest, ?string $previous): string
    {
        return match (true) {
            $latest === null => 'unknown',
            $latest === 'down' => $previous === 'down' ? 'down' : 'slow',
            default => $latest,
        };
    }

    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
