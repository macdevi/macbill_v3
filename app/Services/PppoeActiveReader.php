<?php

namespace App\Services;

use App\Models\NetworkRouter;
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Query;
use RuntimeException;
use Throwable;

class PppoeActiveReader
{
    /**
     * Hanya membaca sesi PPPoE aktif: nama, caller ID, dan alamat.
     *
     * @return array<int, array{name: string, caller_id: string, address: ?string}>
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
                'socket_timeout' => 10,
                'socket_blocking' => true,
                'throw_timeout_exception' => true,
                'attempts' => 1,
                'delay' => 1,
            ]));

            $response = $client->query(
                (new Query('/ppp/active/print'))->equal('.proplist', 'name,caller-id,address,service')
            )->read();

            if (! is_array($response) || count($response) > 20000) {
                throw new RuntimeException('Unsupported session response');
            }

            $result = [];

            foreach ($response as $row) {
                if (
                    ! is_array($row) ||
                    ! isset($row['name'], $row['caller-id']) ||
                    ! is_string($row['name']) ||
                    ! is_string($row['caller-id']) ||
                    ($row['service'] ?? 'pppoe') !== 'pppoe'
                ) {
                    continue;
                }

                $result[] = [
                    'name' => $row['name'],
                    'caller_id' => $row['caller-id'],
                    'address' => isset($row['address']) && is_string($row['address']) ? $row['address'] : null,
                ];
            }

            return $result;
        } finally {
            if ($client !== null && method_exists($client, 'disconnect')) {
                try {
                    $client->disconnect();
                } catch (Throwable $ignored) {
                }
            }
        }
    }
}
