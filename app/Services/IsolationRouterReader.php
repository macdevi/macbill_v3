<?php

namespace App\Services;

use App\Models\NetworkRouter;

/**
 * Pembaca profil akun PPPoE yang hanya membaca. Tidak pernah menulis ke router.
 */
class IsolationRouterReader extends CustomerPppActionGateway
{
    public function profileOf(NetworkRouter $router, string $username): string
    {
        if (trim($username) === '') {
            throw new \InvalidArgumentException('Username kosong.');
        }

        try {
            $this->open($router);

            $rows = $this->query(
                '/ppp/secret/print',
                ['.proplist' => '.id,name,profile'],
                ['name' => $username]
            );

            if (
                count($rows) !== 1
                || ($rows[0]['name'] ?? null) !== $username
                || ! is_string($rows[0]['profile'] ?? null)
            ) {
                throw new \RuntimeException('Akun router tidak dapat dipastikan.');
            }

            return $rows[0]['profile'];
        } finally {
            $this->close();
        }
    }
}
