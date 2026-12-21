<?php

namespace App\Console\Commands;

use App\Models\ServiceCheck;
use App\Models\ServiceTarget;
use Illuminate\Console\Command;

class CheckServices extends Command
{
    private const SLOW_MS = 300;

    protected $signature = 'services:check';

    protected $description = 'Ukur ping TCP ke layanan populer (sosmed, online shop, game) dari jaringan ini';

    public function handle(): int
    {
        $all = ServiceTarget::query()->where('enabled', true)->orderBy('id')->get()->values()->all();
        $pings = $this->tcpPing($all);
        $now = now();
        $rows = [];

        foreach ($all as $index => $target) {
            $ping = $pings[$index] ?? null;

            if ($ping === null) {
                $previous = ServiceCheck::query()
                    ->where('service_target_id', $target->id)
                    ->orderByDesc('checked_at')
                    ->orderByDesc('id')
                    ->first();
                $status = $previous !== null && $previous->latency_ms === null ? 'down' : 'slow';
            } else {
                $status = $ping >= self::SLOW_MS ? 'slow' : 'ok';
            }

            $rows[] = [
                'service_target_id' => $target->id,
                'status' => $status,
                'latency_ms' => $ping,
                'http_code' => null,
                'checked_at' => $now,
            ];
            $this->line($this->text($target->name).': '.$status.($ping !== null ? ' ('.$ping.' ms)' : ''));
        }

        if ($rows !== []) {
            ServiceCheck::query()->insert($rows);
        }

        ServiceCheck::query()->where('checked_at', '<', now()->subDays(30))->delete();

        return self::SUCCESS;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Ping versi TCP: waktu jabat tangan TCP saja (tanpa DNS dan TLS), nilai tengah dari 3 percobaan.
     *
     * @param  array<int, ServiceTarget>  $targets
     * @return array<int, int>
     */
    private function tcpPing(array $targets, int $rounds = 3): array
    {
        $addresses = [];
        foreach ($targets as $index => $target) {
            $url = $this->text($target->url);
            $host = parse_url($url, PHP_URL_HOST);
            $port = parse_url($url, PHP_URL_PORT);
            $scheme = parse_url($url, PHP_URL_SCHEME);
            if (! is_string($host)) {
                continue;
            }
            $ip = gethostbyname($host);
            if ($ip === $host) {
                continue;
            }
            $addresses[$index] = 'tcp://'.$ip.':'.(is_int($port) ? $port : ($scheme === 'http' ? 80 : 443));
        }

        $samples = [];
        for ($round = 0; $round < $rounds; $round++) {
            $pending = [];
            $started = [];

            foreach ($addresses as $index => $address) {
                $socket = @stream_socket_client($address, $errno, $error, 0, STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
                if ($socket === false) {
                    continue;
                }
                stream_set_blocking($socket, false);
                $pending[$index] = $socket;
                $started[$index] = hrtime(true);
            }

            $deadline = hrtime(true) + 2_000_000_000;
            while ($pending !== [] && hrtime(true) < $deadline) {
                $read = null;
                $write = array_values($pending);
                $except = null;
                if (stream_select($read, $write, $except, 0, 20000) < 1) {
                    continue;
                }
                $moment = hrtime(true);
                foreach ($pending as $index => $socket) {
                    if (! in_array($socket, $write, true)) {
                        continue;
                    }
                    if (@stream_socket_get_name($socket, true) !== false) {
                        $samples[$index][] = (int) round(($moment - $started[$index]) / 1_000_000);
                    }
                    fclose($socket);
                    unset($pending[$index]);
                }
            }

            foreach ($pending as $socket) {
                fclose($socket);
            }
            usleep(50000);
        }

        $result = [];
        foreach ($samples as $index => $values) {
            sort($values);
            $result[$index] = max(1, $values[intdiv(count($values), 2)]);
        }

        return $result;
    }
}
