<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencegat POST /login yang berisi kode pelanggan (PLG-nnn). Selain itu
 * alur login admin (Fortify) berjalan seperti biasa.
 */
class PortalLogin
{
    public const MAX_ATTEMPTS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        if (
            ! $request->isMethod('POST')
            || ! $request->routeIs('login.store')
            || Auth::check()
        ) {
            return $next($request);
        }

        $login = trim((string) $request->input('login'));

        if (! preg_match('/^PLG-(\d{1,9})$/i', $login, $match)) {
            return $next($request);
        }

        $key = 'portal-login:'.Str::lower($login).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'login' => 'Terlalu banyak percobaan. Coba lagi dalam '
                    .RateLimiter::availableIn($key).' detik.',
            ]);
        }

        $password = (string) $request->input('password');
        $customer = Customer::find((int) $match[1]);

        if ($customer === null || ! $this->passwordMatches($customer, $password)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'login' => 'Kode pelanggan atau password salah.',
            ]);
        }

        if ($customer->service_status !== 'active') {
            throw ValidationException::withMessages([
                'login' => 'Layanan belum aktif atau sudah berhenti. Hubungi admin wilayah Anda.',
            ]);
        }

        RateLimiter::clear($key);

        $request->session()->regenerate();
        $request->session()->put([
            'portal_customer_id' => (int) $customer->id,
            'portal_last_activity' => time(),
        ]);

        return redirect()->route('portal.home');
    }

    private function passwordMatches(Customer $customer, string $password): bool
    {
        $stored = (string) rescue(
            fn () => (string) $customer->pppoe_password,
            '',
            false
        );

        return $stored !== '' && hash_equals($stored, $password);
    }
}
