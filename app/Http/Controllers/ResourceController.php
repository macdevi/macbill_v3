<?php

namespace App\Http\Controllers;

class ResourceController extends Controller
{
    public function index()
    {
        return view('resource');
    }

    public function data()
    {
        $load = sys_getloadavg();
        $mem = $this->meminfo();
        $used = $mem['MemTotal'] - $mem['MemAvailable'];
        $cpu = $this->cpuUsage();

        return response()->json([
            'time' => round(microtime(true), 2),
            'host' => gethostname(),
            'kernel' => php_uname('r'),
            'uptime' => (int) explode(' ', file_get_contents('/proc/uptime'))[0],
            'temps' => $this->temps(),
            'cpu' => $cpu,
            'load' => ['m1' => round($load[0], 2), 'm5' => round($load[1], 2), 'm15' => round($load[2], 2), 'cores' => count($cpu['cores'])],
            'mem' => [
                'total' => $mem['MemTotal'],
                'used' => $used,
                'cached' => ($mem['Buffers'] ?? 0) + ($mem['Cached'] ?? 0),
                'pct' => round($used / $mem['MemTotal'] * 100, 1),
            ],
            'swap' => [
                'total' => $mem['SwapTotal'] ?? 0,
                'used' => ($mem['SwapTotal'] ?? 0) - ($mem['SwapFree'] ?? 0),
                'pct' => ($mem['SwapTotal'] ?? 0) > 0 ? round((($mem['SwapTotal'] - $mem['SwapFree']) / $mem['SwapTotal']) * 100, 1) : 0,
            ],
            'disks' => $this->disks(),
            'net' => $this->net(),
            'services' => $this->services(),
            'procs' => $this->procs(),
        ]);
    }

    private function meminfo(): array
    {
        $mem = [];
        foreach (file('/proc/meminfo') as $line) {
            [$k, $v] = explode(':', $line, 2);
            $mem[$k] = (int) filter_var($v, FILTER_SANITIZE_NUMBER_INT) * 1024;
        }

        return $mem;
    }

    private function cpuSample(): array
    {
        $out = [];
        foreach (file('/proc/stat') as $l) {
            if (strncmp($l, 'cpu', 3) !== 0) {
                break;
            }
            $p = preg_split('/\s+/', trim($l));
            $name = array_shift($p);
            $f = array_map('intval', $p);
            $out[$name] = [array_sum(array_slice($f, 0, 8)), ($f[3] ?? 0) + ($f[4] ?? 0)];
        }

        return $out;
    }

    private function cpuUsage(): array
    {
        $a = $this->cpuSample();
        usleep(300000);
        $b = $this->cpuSample();

        $pct = function ($n) use ($a, $b) {
            $dt = $b[$n][0] - $a[$n][0];

            return $dt > 0 ? round((1 - ($b[$n][1] - $a[$n][1]) / $dt) * 100, 1) : 0.0;
        };

        $cores = [];
        foreach (array_keys($b) as $n) {
            if ($n === 'cpu') {
                continue;
            }
            $i = (int) substr($n, 3);
            $fq = "/sys/devices/system/cpu/cpu{$i}/cpufreq/scaling_cur_freq";
            $cores[] = [
                'pct' => $pct($n),
                'mhz' => is_readable($fq) ? (int) round(((int) file_get_contents($fq)) / 1000) : null,
            ];
        }

        return ['total' => $pct('cpu'), 'cores' => $cores];
    }

    private function temps(): array
    {
        $out = [];
        foreach (glob('/sys/class/thermal/thermal_zone*') ?: [] as $z) {
            if (! is_readable("$z/temp")) {
                continue;
            }
            $out[] = [
                'name' => is_readable("$z/type") ? trim(file_get_contents("$z/type")) : basename($z),
                'c' => round((int) file_get_contents("$z/temp") / 1000, 1),
            ];
        }

        return $out;
    }

    private function disks(): array
    {
        $fsOk = ['ext4', 'ext3', 'xfs', 'btrfs', 'f2fs', 'vfat', 'exfat', 'ntfs', 'ntfs3'];
        $seen = [];
        $res = [];
        foreach (file('/proc/mounts') as $l) {
            $p = explode(' ', $l);
            if (count($p) < 3 || ! in_array($p[2], $fsOk) || isset($seen[$p[0]])) {
                continue;
            }
            $seen[$p[0]] = true;
            $mp = str_replace('\040', ' ', $p[1]);
            $t = @disk_total_space($mp);
            if (! $t) {
                continue;
            }
            $u = $t - disk_free_space($mp);
            $res[] = ['dev' => $p[0], 'mount' => $mp, 'fs' => $p[2], 'used' => $u, 'total' => $t, 'pct' => round($u / $t * 100, 1)];
        }

        return $res;
    }

    private function net(): array
    {
        $out = [];
        foreach (array_slice(file('/proc/net/dev'), 2) as $l) {
            [$name, $rest] = explode(':', $l, 2);
            $name = trim($name);
            if ($name === 'lo') {
                continue;
            }
            $f = preg_split('/\s+/', trim($rest));
            $out[] = ['name' => $name, 'rx' => (int) $f[0], 'tx' => (int) $f[8]];
        }

        return $out;
    }

    private function services(): array
    {
        if (! function_exists('shell_exec')) {
            return [];
        }
        $names = ['mysql', 'mariadb', 'nginx', 'apache2', 'php8.3-fpm', 'php8.2-fpm', 'php8.1-fpm', 'cron', 'ssh'];
        $raw = (string) @shell_exec('systemctl show '.implode(' ', array_map(fn ($n) => $n.'.service', $names)).' -p Id -p LoadState -p ActiveState 2>/dev/null');
        $out = [];
        foreach (preg_split("/\n\n/", trim($raw)) as $block) {
            $kv = [];
            foreach (explode("\n", $block) as $line) {
                if (strpos($line, '=') === false) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $kv[$k] = $v;
            }
            if (($kv['LoadState'] ?? '') !== 'loaded') {
                continue;
            }
            $out[] = ['name' => str_replace('.service', '', $kv['Id'] ?? '?'), 'state' => $kv['ActiveState'] ?? '?'];
        }

        return $out;
    }

    private function procs(): array
    {
        if (! function_exists('shell_exec')) {
            return ['count' => 0, 'cpu' => [], 'mem' => []];
        }
        $raw = (string) @shell_exec('ps -eo pid,comm,pcpu,pmem,rss --no-headers 2>/dev/null');
        $rows = [];
        foreach (explode("\n", trim($raw)) as $l) {
            $p = preg_split('/\s+/', trim($l));
            if (count($p) < 5) {
                continue;
            }
            $rows[] = ['pid' => (int) $p[0], 'name' => $p[1], 'cpu' => (float) $p[2], 'mem' => (float) $p[3], 'rss' => (int) $p[4] * 1024];
        }
        $byCpu = $rows;
        usort($byCpu, fn ($a, $b) => $b['cpu'] <=> $a['cpu']);
        $byMem = $rows;
        usort($byMem, fn ($a, $b) => $b['rss'] <=> $a['rss']);

        return ['count' => count($rows), 'cpu' => array_slice($byCpu, 0, 5), 'mem' => array_slice($byMem, 0, 5)];
    }
}
