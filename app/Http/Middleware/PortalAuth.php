<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melindungi rute /portal. Pelanggan dikenali dari id di sesi, dimuat ulang
 * dari database pada setiap request agar perubahan status langsung berlaku.
 */
class PortalAuth
{
    public const IDLE_SECONDS = 1800;

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $id = (int) $session->get('portal_customer_id');
        $last = (int) $session->get('portal_last_activity');

        $customer = $id > 0 && (time() - $last) <= self::IDLE_SECONDS
            ? Customer::find($id)
            : null;

        if ($customer === null || $customer->service_status !== 'active') {
            $session->forget(['portal_customer_id', 'portal_last_activity']);

            return redirect()->route('login')->withErrors([
                'login' => 'Sesi berakhir atau layanan tidak aktif. Silakan masuk lagi.',
            ]);
        }

        $session->put('portal_last_activity', time());
        $request->attributes->set('portal_customer', $customer);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
