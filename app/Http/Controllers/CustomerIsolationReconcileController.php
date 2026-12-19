<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerNetworkAction;
use App\Services\CustomerIsolation;
use App\Services\CustomerIsolationReconciler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerIsolationReconcileController extends Controller
{
    public function store(
        Request $request,
        Customer $customer,
        CustomerIsolationReconciler $reconciler
    ): RedirectResponse {
        abort_unless(
            CustomerIsolation::available(),
            503,
            'Fitur isolir belum aktif atau tabel pendukung belum siap.'
        );

        $action = CustomerNetworkAction::where('customer_id', $customer->id)
            ->where('status', 'uncertain')
            ->whereNotNull('open_customer_id')
            ->latest('id')
            ->first();

        if (! $action) {
            return redirect()->route('customers.index')->withErrors([
                'isolation' => 'Tidak ada tindakan yang perlu diperiksa untuk pelanggan ini.',
            ]);
        }

        $outcome = $reconciler->reconcile($action->id, $request->user());

        if (in_array($outcome['result'], ['applied', 'not_applied'], true)) {
            return redirect()->route('customers.index')
                ->with('status', $outcome['message']);
        }

        return redirect()->route('customers.index')
            ->withErrors(['isolation' => $outcome['message']]);
    }
}
