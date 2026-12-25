<?php

namespace App\Concerns;

use App\Models\Customer;
use Illuminate\Http\Request;

trait ResolvesPortalCustomer
{
    /**
     * Pelanggan yang sedang login di portal (diset oleh middleware PortalAuth).
     */
    protected function portalCustomer(Request $request): Customer
    {
        $customer = $request->attributes->get('portal_customer');

        if (! $customer instanceof Customer) {
            abort(403);
        }

        return $customer;
    }
}
