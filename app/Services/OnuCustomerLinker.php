<?php

namespace App\Services;

class OnuCustomerLinker
{
    public const SKIP_LABELS = [
        'bukan_cocok' => 'belum berstatus cocok',
        'tanpa_pelanggan' => 'tidak ada pelanggan dengan username itu',
        'pelanggan_ganda' => 'username dimiliki lebih dari satu pelanggan',
        'sudah_tertaut' => 'sudah tertaut',
        'berbeda' => 'sudah tertaut ke pelanggan lain',
        'pelanggan_terpakai' => 'pelanggan sudah dipakai ONU lain',
    ];

    /**
     * Susun rencana tautan ONU ke pelanggan. Hanya baris berstatus cocok yang
     * username-nya dimiliki tepat satu pelanggan yang ditautkan. Murni hitungan,
     * tidak menyentuh database.
     *
     * Bila $allowMove true (dipakai penaut otomatis), bukti baru boleh memindahkan
     * tautan: pelanggan yang masih tertaut ke ONU lama diambil oleh ONU baru, dan
     * ONU yang tertaut ke pelanggan lain diganti. Bila dua ONU sama-sama cocok untuk
     * satu pelanggan, keduanya dilewati. Hilangnya bukti tidak pernah melepas tautan.
     * 'releases' berisi id ONU yang tautan lamanya harus dikosongkan lebih dulu.
     *
     * @param  array<int, array<string, mixed>>  $rows  baris dari OnuPppoeMatcher
     * @param  array<string, array<int, int>>  $customerIdsByUsername
     * @param  array<int, int|null>  $currentLinks  id ONU => id pelanggan saat ini
     * @return array{links: array<int, int>, skipped: array<string, int>, releases: array<int, int>}
     */
    public function plan(array $rows, array $customerIdsByUsername, array $currentLinks, bool $allowMove = false): array
    {
        $links = [];
        $releases = [];
        $skipped = array_fill_keys(array_keys(self::SKIP_LABELS), 0);
        $taken = [];

        foreach ($currentLinks as $onuId => $customerId) {
            if ($customerId !== null) {
                $taken[(int) $customerId] = (int) $onuId;
            }
        }

        $claims = $allowMove ? $this->claims($rows, $customerIdsByUsername) : [];

        foreach ($rows as $row) {
            $onuId = $row['id'] ?? null;

            if ($onuId === null || ($row['status'] ?? null) !== 'cocok') {
                $skipped['bukan_cocok']++;

                continue;
            }

            $onuId = (int) $onuId;
            $username = $row['session']['name'] ?? null;
            $ids = $username === null
                ? []
                : array_values(array_unique($customerIdsByUsername[$username] ?? []));

            if ($ids === []) {
                $skipped['tanpa_pelanggan']++;

                continue;
            }

            if (count($ids) > 1) {
                $skipped['pelanggan_ganda']++;

                continue;
            }

            $customerId = (int) $ids[0];
            $current = $currentLinks[$onuId] ?? null;

            if ($allowMove && count($claims[$customerId] ?? []) > 1) {
                $skipped['pelanggan_terpakai']++;

                continue;
            }

            if ($current !== null && (int) $current === $customerId) {
                $skipped['sudah_tertaut']++;

                continue;
            }

            if ($current !== null) {
                if (! $allowMove) {
                    $skipped['berbeda']++;

                    continue;
                }

                $releases[$onuId] = true;

                if (($taken[(int) $current] ?? null) === $onuId) {
                    unset($taken[(int) $current]);
                }
            }

            $holder = $taken[$customerId] ?? null;

            if ($holder !== null && $holder !== $onuId) {
                if (! $allowMove) {
                    $skipped['pelanggan_terpakai']++;

                    continue;
                }

                $releases[$holder] = true;
            }

            $links[$onuId] = $customerId;
            $taken[$customerId] = $onuId;
        }

        return ['links' => $links, 'skipped' => $skipped, 'releases' => array_keys($releases)];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, array<int, int>>  $customerIdsByUsername
     * @return array<int, array<int, bool>> id pelanggan => id ONU yang mengklaimnya
     */
    private function claims(array $rows, array $customerIdsByUsername): array
    {
        $claims = [];

        foreach ($rows as $row) {
            $onuId = $row['id'] ?? null;
            $username = $row['session']['name'] ?? null;

            if ($onuId === null || $username === null || ($row['status'] ?? null) !== 'cocok') {
                continue;
            }

            $ids = array_values(array_unique($customerIdsByUsername[$username] ?? []));

            if (count($ids) === 1) {
                $claims[(int) $ids[0]][(int) $onuId] = true;
            }
        }

        return $claims;
    }
}
