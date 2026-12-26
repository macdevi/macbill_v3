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
}
