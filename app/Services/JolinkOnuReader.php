<?php

namespace App\Services;

use App\Models\Olt;
use RuntimeException;
use Throwable;

/**
 * Membaca daftar ONU dari OLT Jo-Link (V-SOL V1600GS, GPON, enterprise 37950).
 *
 * OID dicocokkan dengan perangkat asli pada tabel manajemen GPON
 * 37950.1.1.6.1.1 dengan indeks baris 'PON.ONU': fase di 1.1.5 (3 = online),
 * serial di 2.1.5, equipment ID di 2.1.6, kode vendor ONU di 4.1.3, nama di
 * 4.1.24, dan Rx di 3.1.7 (string dBm). Fase selain 3 disimpan sebagai
 * offline; arti kode lainnya belum diverifikasi. OLT ini tidak menyediakan
 * jarak lewat SNMP, jadi distance_m selalu null. Serial ONU disimpan di kolom
 * mac. snmp_index = nomor PON * 1000 + nomor ONU.
 *
 * Lewat IP publik, paket SNMP ke OLT ini kadang hilang. Timeout dibuat pendek
 * dengan beberapa kali ulang supaya paket yang hilang cepat pulih.
 */
class JolinkOnuReader
{
    private const BASE = '1.3.6.1.4.1.37950.1.1.6.1.1';

    private const OID_PHASE = self::BASE.'.1.1.5';

    private const OID_SERIAL = self::BASE.'.2.1.5';

    private const OID_MODEL = self::BASE.'.2.1.6';

    private const OID_RX = self::BASE.'.3.1.7';

    private const OID_VENDOR = self::BASE.'.4.1.3';

    private const OID_NAME = self::BASE.'.4.1.24';

    private const PHASE_ONLINE = 3;

    private const TIMEOUT_US = 2000000;

    private const RETRIES = 4;

    private const MAX_ONUS = 1024;

    private const INDEX_STEP = 1000;

    /**
     * @return list<array{snmp_index: int, pon_port: int, onu_number: int, name: ?string, mac: ?string, vendor: ?string, model: ?string, status_code: ?int, rx_power: ?float, distance_m: ?int}>
     */
    public function read(Olt $olt): array
    {
        $phase = $this->byIndex($this->walk($olt, self::OID_PHASE));
        $serials = $this->byIndex($this->optionalWalk($olt, self::OID_SERIAL));
        $models = $this->byIndex($this->optionalWalk($olt, self::OID_MODEL));
        $vendors = $this->byIndex($this->optionalWalk($olt, self::OID_VENDOR));
        $names = $this->byIndex($this->optionalWalk($olt, self::OID_NAME));
        $rx = $this->byIndex($this->optionalWalk($olt, self::OID_RX));

        ksort($phase);

        $rows = [];
        foreach ($phase as $index => $rawPhase) {
            $pon = intdiv($index, self::INDEX_STEP);
            $onu = $index % self::INDEX_STEP;

            $rows[] = [
                'snmp_index' => $index,
                'pon_port' => $pon,
                'onu_number' => $onu,
                'name' => $this->text($names[$index] ?? null, 100) ?? 'GPON0/'.$pon.':'.$onu,
                'mac' => $this->text($serials[$index] ?? null, 17),
                'vendor' => $this->text($vendors[$index] ?? null, 40),
                'model' => $this->text($models[$index] ?? null, 40),
                'status_code' => $this->status($rawPhase),
                'rx_power' => $this->rx($rx[$index] ?? null),
                'distance_m' => null,
            ];

            if (count($rows) >= self::MAX_ONUS) {
                break;
            }
        }

        return $rows;
    }

    private function status(string $raw): ?int
    {
        if (preg_match('/([0-9]+)[)]?$/', trim($raw), $match) !== 1) {
            return null;
        }

        return (int) $match[1] === self::PHASE_ONLINE
            ? \App\Models\OltOnu::STATUS_ONLINE
            : \App\Models\OltOnu::STATUS_OFFLINE;
    }

    /**
     * Rx berupa string dBm, misalnya '-18.04'. Nilai 0 atau di luar rentang
     * adalah placeholder ONU yang tidak aktif.
     */
    private function rx(?string $raw): ?float
    {
        if ($raw === null || preg_match('/-?[0-9]+(?:[.][0-9]+)?/', $raw, $match) !== 1) {
            return null;
        }

        $value = (float) $match[0];

        return $value >= 0 || $value < -60 ? null : round($value, 2);
    }

    private function text(?string $raw, int $max): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = trim(str_replace(chr(0), '', $raw));
        $value = trim($value, chr(34));
        $value = trim((string) preg_replace('/[[:cntrl:]]/', '', mb_scrub($value)));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * @param  array<string, string>  $rows
     * @return array<int, string>
     */
    private function byIndex(array $rows): array
    {
        $result = [];
        foreach ($rows as $oid => $value) {
            if (preg_match('#[.]([0-9]+)[.]([0-9]+)$#', (string) $oid, $match) !== 1) {
                continue;
            }

            if ((int) $match[2] >= self::INDEX_STEP) {
                continue;
            }

            $result[(int) $match[1] * self::INDEX_STEP + (int) $match[2]] = $value;
        }

        return $result;
    }

    /**
     * @param  non-empty-string  $oid
     * @return array<string, string>
     */
    private function optionalWalk(Olt $olt, string $oid): array
    {
        try {
            return $this->walk($olt, $oid);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  non-empty-string  $oid
     * @return array<string, string>
     */
    protected function walk(Olt $olt, string $oid): array
    {
        if (! function_exists('snmp2_real_walk')) {
            throw new RuntimeException('Ekstensi PHP SNMP belum aktif di server.');
        }

        $community = (string) $olt->snmp_community;
        if ($community === '') {
            throw new RuntimeException('Community SNMP belum diisi.');
        }

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        $target = $olt->host.':'.$olt->snmp_port;

        $rows = $olt->snmp_version === '1'
            ? snmprealwalk($target, $community, $oid, self::TIMEOUT_US, self::RETRIES)
            : snmp2_real_walk($target, $community, $oid, self::TIMEOUT_US, self::RETRIES);

        if ($rows === false) {
            throw new RuntimeException('Tidak ada respons SNMP.');
        }

        $clean = [];
        foreach ($rows as $key => $value) {
            $clean[(string) $key] = (string) $value;
        }

        return $clean;
    }
}
