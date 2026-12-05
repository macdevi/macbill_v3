<?php

namespace App\Services;

use App\Models\Olt;
use RuntimeException;

/**
 * Membaca informasi umum OLT lewat SNMP standar (MIB-II). OID khusus
 * tiap merek (ONU, redaman) belum dipakai karena harus diverifikasi
 * pada perangkat asli.
 */
class OltSnmpReader
{
    private const SYS_DESCR = '1.3.6.1.2.1.1.1.0';

    private const SYS_UPTIME = '1.3.6.1.2.1.1.3.0';

    private const SYS_NAME = '1.3.6.1.2.1.1.5.0';

    private const IF_DESCR = '1.3.6.1.2.1.2.2.1.2';

    private const IF_OPER_STATUS = '1.3.6.1.2.1.2.2.1.8';

    private const TIMEOUT_US = 3000000;

    private const RETRIES = 1;

    private const MAX_INTERFACES = 128;

    /**
     * @return array{name: string, description: string, uptime: string, interfaces: list<array{name: string, up: bool}>}
     */
    public function read(Olt $olt): array
    {
        if (! function_exists('snmp2_get')) {
            throw new RuntimeException('Ekstensi PHP SNMP belum aktif di server.');
        }

        snmp_set_valueretrieval(SNMP_VALUE_PLAIN);

        $names = $this->walk($olt, self::IF_DESCR);
        $status = $this->walk($olt, self::IF_OPER_STATUS);

        /** @var array<int|string, bool> $isUp */
        $isUp = [];
        foreach ($status as $oid => $value) {
            $isUp[$this->index($oid)] = preg_match('/(\d+)\)?$/', $value, $match) === 1
                && $match[1] === '1';
        }

        $interfaces = [];
        foreach ($names as $oid => $name) {
            $interfaces[] = [
                'name' => $name,
                'up' => $isUp[$this->index($oid)] ?? false,
            ];

            if (count($interfaces) >= self::MAX_INTERFACES) {
                break;
            }
        }

        return [
            'name' => $this->get($olt, self::SYS_NAME),
            'description' => $this->get($olt, self::SYS_DESCR),
            'uptime' => $this->formatUptime($this->get($olt, self::SYS_UPTIME)),
            'interfaces' => $interfaces,
        ];
    }

    private function target(Olt $olt): string
    {
        return $olt->host.':'.$olt->snmp_port;
    }

    /**
     * @return non-empty-string
     */
    private function community(Olt $olt): string
    {
        $community = (string) $olt->snmp_community;

        if ($community === '') {
            throw new RuntimeException('Community SNMP belum diisi.');
        }

        return $community;
    }

    /**
     * @param  non-empty-string  $oid
     */
    private function get(Olt $olt, string $oid): string
    {
        $community = $this->community($olt);

        $value = $olt->snmp_version === '1'
            ? snmpget($this->target($olt), $community, $oid, self::TIMEOUT_US, self::RETRIES)
            : snmp2_get($this->target($olt), $community, $oid, self::TIMEOUT_US, self::RETRIES);

        if ($value === false) {
            throw new RuntimeException('Tidak ada respons SNMP.');
        }

        return trim((string) $value);
    }

    /**
     * @param  non-empty-string  $oid
     * @return array<string, string>
     */
    private function walk(Olt $olt, string $oid): array
    {
        $community = $this->community($olt);

        $rows = $olt->snmp_version === '1'
            ? snmprealwalk($this->target($olt), $community, $oid, self::TIMEOUT_US, self::RETRIES)
            : snmp2_real_walk($this->target($olt), $community, $oid, self::TIMEOUT_US, self::RETRIES);

        if ($rows === false) {
            throw new RuntimeException('Tidak ada respons SNMP.');
        }

        $clean = [];
        foreach ($rows as $key => $value) {
            $clean[(string) $key] = trim((string) $value);
        }

        return $clean;
    }

    private function index(string $oid): string
    {
        return preg_match('/(\d+)$/', $oid, $match) === 1 ? $match[1] : $oid;
    }

    private function formatUptime(string $raw): string
    {
        if (preg_match('/\((\d+)\)/', $raw, $match) !== 1
            && preg_match('/^(\d+)$/', $raw, $match) !== 1) {
            return $raw;
        }

        $seconds = intdiv((int) $match[1], 100);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $days.' hari '.$hours.' jam '.$minutes.' menit';
    }
}
