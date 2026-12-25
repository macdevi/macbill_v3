<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Services\BillingLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PortalController extends Controller
{
    public function home(Request $request, BillingLedger $ledger): View
    {
        $customer = $this->customer($request);
        $customer->loadMissing('package');

        $open = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        return view('portal.home', [
            'customer' => $customer,
            'packageName' => (string) (data_get($customer->package, 'name') ?? '-'),
            'openCount' => $open->count(),
            'outstanding' => (int) $open->sum(
                fn (Invoice $invoice) => (int) $invoice->total - (int) $invoice->paid_amount
            ),
            'nextDue' => $open->first()?->due_on,
            'balance' => $ledger->balance((int) $customer->id),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['portal_customer_id', 'portal_last_activity']);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda sudah keluar.');
    }

    private function customer(Request $request): Customer
    {
        $customer = $request->attributes->get('portal_customer');

        if (! $customer instanceof Customer) {
            abort(403);
        }

        return $customer;
    }
}
