<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class ResourceController extends Controller
{
    public function index(): View
    {
        return view('resource');
    }

    public function data(): JsonResponse
    {
        $load = sys_getloadavg() ?: [0.0, 0.0, 0.0];
        $mem = $this->meminfo();
        $memTotal = $mem['MemTotal'] ?? 0;
        $used = $memTotal - ($mem['MemAvailable'] ?? 0);
        $swapTotal = $mem['SwapTotal'] ?? 0;
        $swapUsed = $swapTotal - ($mem['SwapFree'] ?? 0);
        $cpu = $this->cpuUsage();

        return response()->json([
            'time' => round(microtime(true), 2),
            'host' => gethostname(),
            'kernel' => php_uname('r'),
            'uptime' => (int) explode(' ', $this->readFile('/proc/uptime'))[0],
            'temps' => $this->temps(),
            'cpu' => $cpu,
            'load' => [
                'm1' => round($load[0], 2),
                'm5' => round($load[1], 2),
                'm15' => round($load[2], 2),
                'cores' => count($cpu['cores']),
            ],
            'mem' => [
                'total' => $memTotal,
                'used' => $used,
                'cached' => ($mem['Buffers'] ?? 0) + ($mem['Cached'] ?? 0),
                'pct' => $memTotal > 0 ? round($used / $memTotal * 100, 1) : 0,
            ],
            'swap' => [
                'total' => $swapTotal,
                'used' => $swapUsed,
                'pct' => $swapTotal > 0 ? round($swapUsed / $swapTotal * 100, 1) : 0,
            ],
            'disks' => $this->disks(),
            'net' => $this->net(),
            'services' => $this->services(),
            'procs' => $this->procs(),
        ]);
    }

    private function readFile(string $path): string
    {
        $content = @file_get_contents($path);

        return $content === false ? '' : $content;
    }

    /**
     * @return list<string>
     */
    private function readLines(string $path): array
    {
        $lines = @file($path);

        return $lines === false ? [] : $lines;
    }

    /**
     * @return array<string, int>
     */
    private function meminfo(): array
    {
        $mem = [];
        foreach ($this->readLines('/proc/meminfo') as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) < 2) {
                continue;
            }
            $mem[$parts[0]] = (int) trim($parts[1]) * 1024;
        }

        return $mem;
    }

    /**
     * @return array<string, array{int, int}>
     */
    private function cpuSample(): array
    {
        $out = [];
        foreach ($this->readLines('/proc/stat') as $line) {
            if (strncmp($line, 'cpu', 3) !== 0) {
                break;
            }
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false) {
                continue;
            }
            $name = (string) array_shift($parts);
            $fields = array_map('intval', $parts);
            $out[$name] = [
                array_sum(array_slice($fields, 0, 8)),
                ($fields[3] ?? 0) + ($fields[4] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array{int, int}>  $a
     * @param  array<string, array{int, int}>  $b
     */
    private function cpuPct(array $a, array $b, string $name): float
    {
        $total = ($b[$name][0] ?? 0) - ($a[$name][0] ?? 0);
        $idle = ($b[$name][1] ?? 0) - ($a[$name][1] ?? 0);

        return $total > 0 ? round((1 - $idle / $total) * 100, 1) : 0.0;
    }

    /**
     * @return array{total: float, cores: list<array{pct: float, mhz: int|null}>}
     */
    private function cpuUsage(): array
    {
        $a = $this->cpuSample();
        usleep(300000);
        $b = $this->cpuSample();

        $cores = [];
        foreach (array_keys($b) as $name) {
            if ($name === 'cpu') {
                continue;
            }
            $index = (int) substr($name, 3);
            $freqFile = "/sys/devices/system/cpu/cpu{$index}/cpufreq/scaling_cur_freq";
            $mhz = null;
            if (is_readable($freqFile)) {
                $mhz = (int) round(((int) $this->readFile($freqFile)) / 1000);
            }
            $cores[] = [
                'pct' => $this->cpuPct($a, $b, $name),
                'mhz' => $mhz,
            ];
        }

        return [
            'total' => $this->cpuPct($a, $b, 'cpu'),
            'cores' => $cores,
        ];
    }

    /**
     * @return list<array{name: string, c: float}>
     */
    private function temps(): array
    {
        $out = [];
        foreach (glob('/sys/class/thermal/thermal_zone*') ?: [] as $zone) {
            if (! is_readable("$zone/temp")) {
                continue;
            }
            $out[] = [
                'name' => is_readable("$zone/type") ? trim($this->readFile("$zone/type")) : basename($zone),
                'c' => round((int) $this->readFile("$zone/temp") / 1000, 1),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{dev: string, mount: string, fs: string, used: float, total: float, pct: float}>
     */
    private function disks(): array
    {
        $fsOk = ['ext4', 'ext3', 'xfs', 'btrfs', 'f2fs', 'vfat', 'exfat', 'ntfs', 'ntfs3'];
        $seen = [];
        $res = [];
        foreach ($this->readLines('/proc/mounts') as $line) {
            $parts = explode(' ', $line);
            if (count($parts) < 3 || ! in_array($parts[2], $fsOk, true) || isset($seen[$parts[0]])) {
                continue;
            }
            $seen[$parts[0]] = true;
            $mount = str_replace('\040', ' ', $parts[1]);
            $total = @disk_total_space($mount);
            $free = @disk_free_space($mount);
            if ($total === false || $free === false || $total <= 0) {
                continue;
            }
            $used = $total - $free;
            $res[] = [
                'dev' => $parts[0],
                'mount' => $mount,
                'fs' => $parts[2],
                'used' => $used,
                'total' => $total,
                'pct' => round($used / $total * 100, 1),
            ];
        }

        return $res;
    }

    /**
     * @return list<array{name: string, rx: int, tx: int}>
     */
    private function net(): array
    {
        $out = [];
        foreach (array_slice($this->readLines('/proc/net/dev'), 2) as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) < 2) {
                continue;
            }
            $name = trim($parts[0]);
            if ($name === 'lo') {
                continue;
            }
            $fields = preg_split('/\s+/', trim($parts[1]));
            if ($fields === false || ! isset($fields[8])) {
                continue;
            }
            $out[] = [
                'name' => $name,
                'rx' => (int) $fields[0],
                'tx' => (int) $fields[8],
            ];
        }

        return $out;
    }

    /**
     * @return list<array{name: string, state: string}>
     */
    private function services(): array
    {
        if (! function_exists('shell_exec')) {
            return [];
        }
        $names = ['mysql', 'mariadb', 'nginx', 'apache2', 'php8.3-fpm', 'php8.2-fpm', 'php8.1-fpm', 'cron', 'ssh'];
        $raw = (string) @shell_exec('systemctl show '.implode(' ', array_map(fn ($n) => $n.'.service', $names)).' -p Id -p LoadState -p ActiveState 2>/dev/null');
        $out = [];
        foreach (explode("\n\n", trim($raw)) as $block) {
            $kv = [];
            foreach (explode("\n", $block) as $line) {
                if (! str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $kv[$k] = $v;
            }
            if (($kv['LoadState'] ?? '') !== 'loaded') {
                continue;
            }
            $out[] = [
                'name' => str_replace('.service', '', $kv['Id'] ?? '?'),
                'state' => $kv['ActiveState'] ?? '?',
            ];
        }

        return $out;
    }

    /**
     * @return array{count: int, cpu: list<array<string, mixed>>, mem: list<array<string, mixed>>}
     */
    private function procs(): array
    {
        if (! function_exists('shell_exec')) {
            return ['count' => 0, 'cpu' => [], 'mem' => []];
        }
        $raw = (string) @shell_exec('ps -eo pid,comm,pcpu,pmem,rss --no-headers 2>/dev/null');
        $rows = [];
        foreach (explode("\n", trim($raw)) as $line) {
            $parts = preg_split('/\s+/', trim($line));
            if ($parts === false || count($parts) < 5) {
                continue;
            }
            $rows[] = [
                'pid' => (int) $parts[0],
                'name' => $parts[1],
                'cpu' => (float) $parts[2],
                'mem' => (float) $parts[3],
                'rss' => (int) $parts[4] * 1024,
            ];
        }
        $byCpu = $rows;
        usort($byCpu, fn ($a, $b) => $b['cpu'] <=> $a['cpu']);
        $byMem = $rows;
        usort($byMem, fn ($a, $b) => $b['rss'] <=> $a['rss']);

        return [
            'count' => count($rows),
            'cpu' => array_slice($byCpu, 0, 5),
            'mem' => array_slice($byMem, 0, 5),
        ];
    }
}
