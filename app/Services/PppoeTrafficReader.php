<?php

namespace App\Services;

use App\Models\NetworkRouter;
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Query;
use RuntimeException;

class PppoeTrafficReader
{
    /**
     * Penghitung byte interface PPPoE dinamis, dengan username sebagai kunci.
     * rx = diterima router dari pelanggan (unggah), tx = dikirim ke pelanggan (unduh).
     *
     * @return array<string, array{rx: int, tx: int}>
     */
    public function read(NetworkRouter $router): array
    {
        $client = null;

        try {
            $client = new Client(new Config([
                'host' => $router->host,
                'port' => (int) $router->port,
                'user' => $router->username,
                'pass' => $router->password,
                'ssl' => (bool) $router->use_tls,
                'ssl_options' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false,
                    'ciphers' => 'DEFAULT',
                ],
                'timeout' => 5,
                'socket_timeout' => 15,
                'socket_blocking' => true,
                'throw_timeout_exception' => true,
                'attempts' => 1,
                'delay' => 1,
            ]));

            $rows = $client->query(
                (new Query('/interface/print'))
                    ->equal('.proplist', 'name,type,rx-byte,tx-byte')
                    ->where('type', 'pppoe-in')
            )->read();

            if (! is_array($rows) || count($rows) > 50000) {
                throw new RuntimeException('Unsupported interface response');
            }

            $result = [];

            foreach ($rows as $row) {
                if (
                    ! is_array($row) ||
                    ! isset($row['name'], $row['rx-byte'], $row['tx-byte']) ||
                    ! is_string($row['name']) ||
                    ! is_numeric($row['rx-byte']) ||
                    ! is_numeric($row['tx-byte']) ||
                    ! preg_match('/^<pppoe-(.+)>$/', $row['name'], $match)
                ) {
                    continue;
                }

                $result[$match[1]] = [
                    'rx' => (int) $row['rx-byte'],
                    'tx' => (int) $row['tx-byte'],
                ];
            }

            return $result;
        } finally {
            if ($client !== null && method_exists($client, 'disconnect')) {
                try {
                    $client->disconnect();
                } catch (\Throwable $ignored) {
                }
            }
        }
    }
}
