<?php

namespace App\Services;

use App\Models\Olt;
use RuntimeException;

/**
 * Membaca daftar ONU dari OLT HSGQ-E04MID (EPON) lewat SNMP.
 *
 * OID sudah dicocokkan dengan perangkat asli: tabel ONU di 50224.3.3.2.1
 * (nama, MAC, status, vendor, model) dan redaman Rx per ONU di
 * 50224.3.3.3.1 kolom 4 dengan satuan 0,01 dBm. Indeks ONU memuat nomor
 * PON pada byte ketiga dan nomor ONU pada byte terakhir. Arti nilai status
 * selain 1 (online) belum diverifikasi.
 */
class HsgqOnuReader
{
    private const OID_NAME = '1.3.6.1.4.1.50224.3.3.2.1.2';

    private const OID_MAC = '1.3.6.1.4.1.50224.3.3.2.1.7';

    private const OID_STATUS = '1.3.6.1.4.1.50224.3.3.2.1.8';

    private const OID_VENDOR = '1.3.6.1.4.1.50224.3.3.2.1.25';

    private const OID_MODEL = '1.3.6.1.4.1.50224.3.3.2.1.26';

    private const OID_RX = '1.3.6.1.4.1.50224.3.3.3.1.4';

    private const NO_VALUE = -2147483648;

    private const TIMEOUT_US = 3000000;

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

        $names = $this->byIndex($this->walk($olt, self::OID_NAME), '/(\d+)$/');
        $macs = $this->byIndex($this->walk($olt, self::OID_MAC), '/(\d+)$/');
        $status = $this->byIndex($this->walk($olt, self::OID_STATUS), '/(\d+)$/');
        $vendors = $this->byIndex($this->walk($olt, self::OID_VENDOR), '/(\d+)$/');
        $models = $this->byIndex($this->walk($olt, self::OID_MODEL), '/(\d+)$/');
        $rx = $this->byIndex($this->walk($olt, self::OID_RX), '/(\d+)\.0\.0$/');

        $rows = [];
        foreach ($names as $index => $rawName) {
            $rows[] = [
                'snmp_index' => $index,
                'pon_port' => ($index >> 8) & 0xFF,
                'onu_number' => $index & 0xFF,
                'name' => $this->text($rawName, 100),
                'mac' => self::normalizeMac($macs[$index] ?? ''),
                'vendor' => $this->text($vendors[$index] ?? '', 50),
                'model' => $this->text($models[$index] ?? '', 50),
                'status_code' => $this->status($status[$index] ?? null),
                'rx_power' => $this->rx($rx[$index] ?? null),
            ];

            if (count($rows) >= self::MAX_ONUS) {
                break;
            }
        }

        return $rows;
    }

    public static function normalizeMac(string $raw): ?string
    {
        $pattern = '/^(?:Hex-STRING:\s*)?([0-9A-Fa-f]{2}(?:[\s:-][0-9A-Fa-f]{2}){5})\s*$/';

        if (preg_match($pattern, $raw, $match) === 1) {
            $hex = strtolower((string) preg_replace('/[^0-9A-Fa-f]/', '', $match[1]));
        } elseif (strlen($raw) === 6) {
            $hex = bin2hex($raw);
        } else {
            return null;
        }

        return implode(':', str_split($hex, 2));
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

    private function text(string $raw, int $max): ?string
    {
        $value = trim(str_replace(chr(0), '', $raw));
        $value = trim($value, '"');
        $value = (string) preg_replace('/[[:cntrl:]]/', '', mb_scrub($value));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    private function status(?string $raw): ?int
    {
        if ($raw === null || preg_match('/(\d+)\)?$/', $raw, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    private function rx(?string $raw): ?float
    {
        if ($raw === null || preg_match('/(-?\d+)\)?$/', $raw, $match) !== 1) {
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
