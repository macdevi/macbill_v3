<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class IdleLock
{
    public const IDLE_SECONDS = 1800;

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $session = $request->session();
        $now = time();

        if (! $session->has('last_activity')) {
            $session->put('last_activity', $now);
        }

        if (! $session->get('locked') && ($now - (int) $session->get('last_activity')) > self::IDLE_SECONDS) {
            $session->put('locked', true);
        }

        if ($session->get('locked')) {
            if ($request->routeIs('lock.*', 'logout')) {
                return $next($request);
            }

            if ($this->isBackground($request)) {
                return response()->json(['message' => 'Sesi dikunci.', 'locked' => true], 423);
            }

            if ($request->isMethod('GET')) {
                $session->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('lock.show');
        }

        if (! $this->isBackground($request)) {
            $session->put('last_activity', $now);
        }

        return $next($request);
    }

    private function isBackground(Request $request): bool
    {
        if ($request->ajax() || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
            return true;
        }

        return in_array($request->header('Sec-Fetch-Mode'), ['cors', 'same-origin', 'no-cors'], true);
    }
}
