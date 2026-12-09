<?php

namespace App\Services;

use App\Models\Olt;
use RuntimeException;

/**
 * Membaca daftar ONU dari OLT C-Data (EPON, MIB NSCRTV, enterprise 17409)
 * lewat SNMP.
 *
 * OID sudah dicocokkan dengan perangkat asli: tabel info ONU di
 * 17409.2.3.4.1.1 (kolom 2 nama, 7 MAC, 8 status operasi) dan redaman Rx di
 * 17409.2.3.4.2.1.4 dengan satuan 0,01 dBm. Status 1 = online, 2 = offline.
 * ONU yang offline tidak punya baris Rx, jadi rx_power menjadi null.
 * Nama berbentuk 'epon 0/1/4 onu 27 label'; label boleh kosong. Indeks ONU:
 * nomor ONU pada 12 bit terendah, nomor PON-1 pada 4 bit berikutnya.
 */
class CdataOnuReader
{
    private const OID_NAME = '1.3.6.1.4.1.17409.2.3.4.1.1.2';

    private const OID_MAC = '1.3.6.1.4.1.17409.2.3.4.1.1.7';

    private const OID_STATUS = '1.3.6.1.4.1.17409.2.3.4.1.1.8';

    private const OID_RX = '1.3.6.1.4.1.17409.2.3.4.2.1.4';

    private const NO_VALUE = -2147483648;

    private const TIMEOUT_US = 5000000;

    private const RETRIES = 1;

    private const MAX_ONUS = 1024;

    /**
     * @return list<array{snmp_index: int, pon_port: int, onu_number: int, name: ?string, mac: ?string, vendor: ?string, model: ?string, status_code: ?int, rx_power: ?float}>
     */
    public function read(Olt $olt): array
    {
        if (! function_exists('snmp2_real_walk')) {
            throw new RuntimeException('Ekstensi PHP SNMP belum aktif di server.');
        }

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        $names = $this->byIndex($this->walk($olt, self::OID_NAME), '#([0-9]+)$#');
        $macs = $this->byIndex($this->walk($olt, self::OID_MAC), '#([0-9]+)$#');
        $status = $this->byIndex($this->walk($olt, self::OID_STATUS), '#([0-9]+)$#');
        $rx = $this->byIndex($this->walk($olt, self::OID_RX), '#([0-9]+)[.][0-9]+[.][0-9]+$#');

        $rows = [];
        foreach ($names as $index => $rawName) {
            $parsed = $this->parseName($rawName, $index);

            $rows[] = [
                'snmp_index' => $index,
                'pon_port' => $parsed['pon'],
                'onu_number' => $parsed['onu'],
                'name' => $parsed['label'],
                'mac' => HsgqOnuReader::normalizeMac($macs[$index] ?? ''),
                'vendor' => null,
                'model' => null,
                'status_code' => $this->status($status[$index] ?? null),
                'rx_power' => $this->rx($rx[$index] ?? null),
            ];

            if (count($rows) >= self::MAX_ONUS) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @return array{pon: int, onu: int, label: ?string}
     */
    private function parseName(string $raw, int $index): array
    {
        $text = $this->clean($raw);
        $pattern = '#^epon[[:space:]]+[0-9]+/[0-9]+/([0-9]+)[[:space:]]+onu[[:space:]]+([0-9]+)(?:[[:space:]]+(.*))?$#is';

        if (preg_match($pattern, $text, $match) === 1) {
            $label = trim($match[3] ?? '');

            return [
                'pon' => (int) $match[1],
                'onu' => (int) $match[2],
                'label' => $label === '' ? null : mb_substr($label, 0, 100),
            ];
        }

        return [
            'pon' => (($index >> 12) & 0xF) + 1,
            'onu' => $index & 0xFFF,
            'label' => $text === '' ? null : mb_substr($text, 0, 100),
        ];
    }

    private function clean(string $raw): string
    {
        $value = trim(str_replace(chr(0), '', $raw));
        $value = trim($value, chr(34));

        return trim((string) preg_replace('/[[:cntrl:]]/', '', mb_scrub($value)));
    }

    /**
     * @param  array<string, string>  $rows
     * @return array<int, string>
     */
    private function byIndex(array $rows, string $pattern): array
    {
        $result = [];
        foreach ($rows as $oid => $value) {
            if (preg_match($pattern, (string) $oid, $match) === 1) {
                $result[(int) $match[1]] = $value;
            }
        }

        return $result;
    }

    private function status(?string $raw): ?int
    {
        if ($raw === null || preg_match('/([0-9]+)[)]?$/', $raw, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    private function rx(?string $raw): ?float
    {
        if ($raw === null || preg_match('/(-?[0-9]+)[)]?$/', $raw, $match) !== 1) {
            return null;
        }

        $value = (int) $match[1];
        if ($value === self::NO_VALUE || abs($value) > 6000) {
            return null;
        }

        return $value / 100;
    }

    /**
     * @param  non-empty-string  $oid
     * @return array<string, string>
     */
    private function walk(Olt $olt, string $oid): array
    {
        $community = (string) $olt->snmp_community;
        if ($community === '') {
            throw new RuntimeException('Community SNMP belum diisi.');
        }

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
