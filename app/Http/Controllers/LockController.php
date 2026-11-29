<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class LockController
{
    public function show(Request $request)
    {
        if (! $request->session()->get('locked')) {
            return redirect()->route('dashboard');
        }

        return view('lock', ['user' => $request->user()]);
    }

    public function unlock(Request $request)
    {
        $request->session()->forget('locked');
        $request->session()->put('last_activity', time());

        return redirect()->intended(route('dashboard'));
    }

    public function ping(Request $request)
    {
        if ($request->session()->get('locked')) {
            return response()->json(['locked' => true], 423);
        }

        $request->session()->put('last_activity', time());

        return response()->noContent();
    }

    public function lockNow(Request $request)
    {
        $request->session()->put('locked', true);

        return response()->noContent();
    }
}
