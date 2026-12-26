<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\InternetPackage;
use Illuminate\Database\Eloquent\Collection;

class OfferedPackages
{
    /**
     * Paket yang boleh diajukan pelanggan: dipilih untuk routernya, aktif,
     * jenis layanan sama, bukan paket saat ini, dan terpetakan ke router (PPPoE).
     *
     * @return Collection<int, InternetPackage>
     */
    public static function forCustomer(Customer $customer): Collection
    {
        if ($customer->network_router_id === null) {
            return new Collection;
        }

        $routerId = (int) $customer->network_router_id;

        return InternetPackage::query()
            ->where('is_active', true)
            ->where('service_type', $customer->service_type)
            ->where('id', '!=', (int) $customer->internet_package_id)
            ->whereHas('offeredRouters', fn ($query) => $query->where('network_routers.id', $routerId))
            ->where(function ($query) use ($routerId) {
                $query->where('service_type', 'static')
                    ->orWhereHas('routers', fn ($routers) => $routers->where('network_routers.id', $routerId));
            })
            ->orderBy('monthly_price')
            ->get();
    }
}
