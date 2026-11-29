<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class LockController
{
    public function show(Request $request): RedirectResponse|View
    {
        if (! $request->session()->get('locked')) {
            return redirect()->route('dashboard');
        }

        return view('lock', ['user' => $request->user()]);
    }

    public function unlock(Request $request): RedirectResponse
    {
        $request->session()->forget('locked');
        $request->session()->put('last_activity', time());

        return redirect()->intended(route('dashboard'));
    }

    public function ping(Request $request): JsonResponse|Response
    {
        if ($request->session()->get('locked')) {
            return response()->json(['locked' => true], 423);
        }

        $request->session()->put('last_activity', time());

        return response()->noContent();
    }

    public function lockNow(Request $request): Response
    {
        $request->session()->put('locked', true);

        return response()->noContent();
    }
}
