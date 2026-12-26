<?php

namespace App\Services;

use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\InternetPackage;
use Carbon\CarbonImmutable;

class CustomerPackageChange
{
    /**
     * Tanggal terbit tagihan berikutnya (WIB). Paket baru dipakai mulai tanggal ini,
     * setelah tagihan periode lama diterbitkan.
     */
    public static function nextEffectiveDate(Customer $customer): ?CarbonImmutable
    {
        $day = $customer->invoice_day ?? BillingSetting::current()->default_invoice_day;

        if ($day === null) {
            return null;
        }

        $today = InvoicePeriod::today();
        $thisMonth = InvoicePeriod::anchor($today->year, $today->month, (int) $day);

        if ($thisMonth->greaterThan($today)) {
            return $thisMonth;
        }

        $next = $today->startOfMonth()->addMonthNoOverflow();

        return InvoicePeriod::anchor($next->year, $next->month, (int) $day);
    }

    public static function validate(Customer $customer, InternetPackage $package): ?string
    {
        if (! $package->is_active) {
            return 'Paket tujuan sudah nonaktif.';
        }

        if ($package->service_type !== $customer->service_type) {
            return 'Jenis layanan paket tujuan tidak sesuai dengan pelanggan.';
        }

        if ((int) $package->id === (int) $customer->internet_package_id) {
            return 'Pelanggan sudah memakai paket ini.';
        }

        if (
            $package->service_type === 'pppoe' &&
            ! $package->routers()->where('network_routers.id', (int) $customer->network_router_id)->exists()
        ) {
            return 'Paket tujuan belum dipetakan pada router pelanggan.';
        }

        return null;
    }

    /**
     * Rencana perubahan di router untuk pindah ke paket baru.
     *
     * @return array{switch: bool, from: ?string, to: ?string, error: ?string}
     */
    public static function networkPlan(Customer $customer, InternetPackage $package): array
    {
        if ($customer->service_type !== 'pppoe') {
            return ['switch' => false, 'from' => null, 'to' => null, 'error' => null];
        }

        if (blank($customer->pppoe_username)) {
            return ['switch' => false, 'from' => null, 'to' => null, 'error' => 'Pelanggan PPPoE belum memiliki username.'];
        }

        $routerId = (int) $customer->network_router_id;
        $current = InternetPackage::find($customer->internet_package_id);

        $from = (string) ($current?->routers()->where('network_routers.id', $routerId)->first()?->pivot->getAttribute('normal_profile') ?? '');
        $to = (string) ($package->routers()->where('network_routers.id', $routerId)->first()?->pivot->getAttribute('normal_profile') ?? '');

        if ($from === '') {
            return ['switch' => false, 'from' => null, 'to' => $to, 'error' => 'Paket saat ini belum punya profil normal pada router pelanggan.'];
        }

        if ($to === '') {
            return ['switch' => false, 'from' => $from, 'to' => null, 'error' => 'Paket tujuan belum punya profil normal pada router pelanggan.'];
        }

        return ['switch' => $from !== $to, 'from' => $from, 'to' => $to, 'error' => null];
    }
}
