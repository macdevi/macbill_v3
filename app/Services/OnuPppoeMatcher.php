<?php

namespace App\Services;

class OnuPppoeMatcher
{
    /** Caller ID PPPoE = MAC ONU dikurangi 8 (hitungan 48-bit). Terbukti pada dua ONU uji. */
    public const EXPECTED_DELTA = -8;

    /**
     * Selisih (caller ID dikurangi MAC ONU) yang diterima sebagai cocok bila lima
     * oktet pertama sama dan hanya ada satu ONU dan satu sesi pada awalan itu.
     * Daftar ini dikonfirmasi pengguna dari sebaran selisih nyata pada OLT HSGQ.
     */
    public const ACCEPTED_DELTAS = [-8, -7, -6, 0, 1];

    public const STATUSES = ['cocok', 'perlu_cek', 'ambigu', 'tidak_ada', 'tanpa_mac'];

    public static function normalizeMac(?string $mac): ?string
    {
        if ($mac === null) {
            return null;
        }

        $hex = strtolower((string) preg_replace('/[^0-9a-fA-F]/', '', $mac));

        return strlen($hex) === 12 ? $hex : null;
    }

    /**
     * @param  array<int, array{id: mixed, mac: ?string, name: ?string}>  $onus
     * @param  array<int, array{name: string, caller_id: string, address?: ?string, router?: ?string}>  $sessions
     * @return array{rows: array<int, array<string, mixed>>, stats: array<string, int>, deltas: array<int, int>}
     */
    public function match(array $onus, array $sessions): array
    {
        $byMac = [];
        $byPrefix = [];

        foreach ($sessions as $session) {
            $mac = self::normalizeMac($session['caller_id'] ?? null);
            $name = (string) ($session['name'] ?? '');

            if ($mac === null || $name === '') {
                continue;
            }

            $info = [
                'name' => $name,
                'caller_id' => (string) $session['caller_id'],
                'address' => $session['address'] ?? null,
                'router' => $session['router'] ?? null,
                'mac' => $mac,
            ];

            $byMac[$mac][$name] = $info;
            $byPrefix[substr($mac, 0, 10)][$mac.'|'.$name] = $info;
        }

        $perPrefix = [];

        foreach ($onus as $onu) {
            $mac = self::normalizeMac($onu['mac'] ?? null);

            if ($mac !== null) {
                $prefix = substr($mac, 0, 10);
                $perPrefix[$prefix] = ($perPrefix[$prefix] ?? 0) + 1;
            }
        }

        $rows = [];

        foreach ($onus as $onu) {
            $mac = self::normalizeMac($onu['mac'] ?? null);

            if ($mac === null) {
                $rows[] = $this->row($onu, 'tanpa_mac');

                continue;
            }

            $prefix = substr($mac, 0, 10);
            $rows[] = $this->classify($onu, $mac, $byMac, $byPrefix[$prefix] ?? [], $perPrefix[$prefix]);
        }

        return ['rows' => $rows] + $this->summarize($rows);
    }

    /**
     * Hitung ulang jumlah per status dan sebaran selisih dari sekumpulan baris.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{stats: array<string, int>, deltas: array<int, int>}
     */
    public function summarize(array $rows): array
    {
        $stats = array_fill_keys(self::STATUSES, 0);
        $deltas = [];

        foreach ($rows as $row) {
            $stats[$row['status']]++;

            if ($row['delta'] !== null) {
                $deltas[$row['delta']] = ($deltas[$row['delta']] ?? 0) + 1;
            }
        }

        ksort($deltas);

        return ['stats' => $stats, 'deltas' => $deltas];
    }

    /**
     * @param  array<string, mixed>  $onu
     * @param  array<string, array<string, array<string, mixed>>>  $byMac
     * @param  array<string, array<string, mixed>>  $samePrefix
     * @return array<string, mixed>
     */
    private function classify(array $onu, string $mac, array $byMac, array $samePrefix, int $onusInPrefix): array
    {
        $expected = sprintf('%012x', hexdec($mac) + self::EXPECTED_DELTA);
        $exact = array_values($byMac[$expected] ?? []);

        if (count($exact) === 1) {
            return $this->row($onu, 'cocok', $exact[0], self::EXPECTED_DELTA);
        }

        if (count($exact) > 1) {
            return $this->row($onu, 'ambigu', null, null, array_column($exact, 'name'));
        }

        $candidates = array_values($samePrefix);

        if ($candidates === []) {
            return $this->row($onu, 'tidak_ada');
        }

        if (count($candidates) === 1 && $onusInPrefix === 1) {
            $delta = (int) (hexdec($candidates[0]['mac']) - hexdec($mac));
            $status = in_array($delta, self::ACCEPTED_DELTAS, true) ? 'cocok' : 'perlu_cek';

            return $this->row($onu, $status, $candidates[0], $delta);
        }

        return $this->row($onu, 'ambigu', null, null, array_values(array_unique(array_column($candidates, 'name'))));
    }

    /**
     * @param  array<string, mixed>  $onu
     * @param  array<string, mixed>|null  $session
     * @param  array<int, string>  $candidates
     * @return array<string, mixed>
     */
    private function row(array $onu, string $status, ?array $session = null, ?int $delta = null, array $candidates = []): array
    {
        return [
            'id' => $onu['id'] ?? null,
            'status' => $status,
            'session' => $session,
            'delta' => $delta,
            'candidates' => $candidates,
            'name_same' => $session !== null && (string) ($onu['name'] ?? '') === $session['name'],
        ];
    }
}
