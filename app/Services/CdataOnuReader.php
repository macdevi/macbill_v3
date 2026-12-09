<?php

namespace App\Services;

use App\Models\Olt;
use RuntimeException;
use Throwable;

/**
 * Membaca daftar ONU dari OLT C-Data (EPON, MIB NSCRTV, enterprise 17409)
 * lewat SNMP.
 *
 * OID sudah dicocokkan dengan perangkat asli: tabel info ONU di
 * 17409.2.3.4.1.1 (kolom 2 nama, 7 MAC, 8 status operasi, 15 jarak dalam meter,
 * 25 kode vendor, 26 equip ID) dan redaman Rx di 17409.2.3.4.2.1.4 dengan
 * satuan 0,01 dBm. Status 1 = online, 2 = offline. ONU yang offline tidak
 * punya baris Rx, jadi rx_power menjadi null. Jarak, vendor, dan equip ID
 * bersifat tambahan: bila gagal dibaca, sinkron tetap jalan tanpa ketiganya.
 * Nama berbentuk 'epon 0/1/4 onu 27 label'; label boleh kosong. Indeks ONU:
 * nomor ONU pada 12 bit terendah, nomor PON-1 pada 4 bit berikutnya.
 */
class CdataOnuReader
{
    private const OID_NAME = '1.3.6.1.4.1.17409.2.3.4.1.1.2';

    private const OID_MAC = '1.3.6.1.4.1.17409.2.3.4.1.1.7';

    private const OID_STATUS = '1.3.6.1.4.1.17409.2.3.4.1.1.8';

    private const OID_DISTANCE = '1.3.6.1.4.1.17409.2.3.4.1.1.15';

    private const OID_VENDOR = '1.3.6.1.4.1.17409.2.3.4.1.1.25';

    private const OID_EQUIP = '1.3.6.1.4.1.17409.2.3.4.1.1.26';

    private const OID_RX = '1.3.6.1.4.1.17409.2.3.4.2.1.4';

    private const NO_VALUE = -2147483648;

    private const TIMEOUT_US = 5000000;

    private const RETRIES = 1;

    private const MAX_ONUS = 1024;

    private const MAX_DISTANCE_M = 100000;

    /**
     * @return list<array{snmp_index: int, pon_port: int, onu_number: int, name: ?string, mac: ?string, vendor: ?string, model: ?string, status_code: ?int, rx_power: ?float, distance_m: ?int}>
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
        $distance = $this->byIndex($this->optionalWalk($olt, self::OID_DISTANCE), '#([0-9]+)$#');
        $vendors = $this->byIndex($this->optionalWalk($olt, self::OID_VENDOR), '#([0-9]+)$#');
        $equips = $this->byIndex($this->optionalWalk($olt, self::OID_EQUIP), '#([0-9]+)$#');

        $rows = [];
        foreach ($names as $index => $rawName) {
            $parsed = $this->parseName($rawName, $index);

            $rows[] = [
                'snmp_index' => $index,
                'pon_port' => $parsed['pon'],
                'onu_number' => $parsed['onu'],
                'name' => $parsed['label'],
                'mac' => HsgqOnuReader::normalizeMac($macs[$index] ?? ''),
                'vendor' => $this->vendor($vendors[$index] ?? null),
                'model' => $this->equipId($equips[$index] ?? null),
                'status_code' => $this->status($status[$index] ?? null),
                'rx_power' => $this->rx($rx[$index] ?? null),
                'distance_m' => $this->distance($distance[$index] ?? null),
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

    private function vendor(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = $this->clean($raw);

        return $value === '' ? null : mb_substr($value, 0, 40);
    }

    /**
     * Equip ID dibaca sebagai 'GM21(0x474d3231)'; yang disimpan hanya 'GM21'.
     */
    private function equipId(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = trim((string) preg_replace('/[(]0x[0-9a-fA-F]+[)]$/', '', $this->clean($raw)));

        return $value === '' ? null : mb_substr($value, 0, 40);
    }

    private function distance(?string $raw): ?int
    {
        if ($raw === null || preg_match('/(-?[0-9]+)[)]?$/', $raw, $match) !== 1) {
            return null;
        }

        $value = (int) $match[1];

        return $value > 0 && $value <= self::MAX_DISTANCE_M ? $value : null;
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
