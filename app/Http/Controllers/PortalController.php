<?php

namespace App\Http\Controllers;

use App\Models\BillingReceipt;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\BillingLedger;
use App\Services\InvoicePeriod;
use App\Services\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PortalController extends Controller
{
    public function home(Request $request, BillingLedger $ledger): View
    {
        $customer = $this->customer($request);
        $customer->loadMissing(['package', 'wilayah']);

        $open = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $totalOpen = (int) $open->sum(fn (Invoice $invoice) => (int) $invoice->total);
        $paidOpen = (int) $open->sum(fn (Invoice $invoice) => (int) $invoice->paid_amount);
        $nextDue = $open->first()?->due_on;

        $dueDays = $nextDue !== null
            ? (int) CarbonImmutable::now(InvoicePeriod::TZ)->startOfDay()->diffInDays(
                CarbonImmutable::parse($nextDue)->startOfDay(),
                false
            )
            : null;

        $phone = WhatsAppMessage::phone((string) data_get($customer->wilayah, 'admin_whatsapp'));

        return view('portal.home', [
            'customer' => $customer,
            'packageName' => (string) (data_get($customer->package, 'name') ?? '-'),
            'openCount' => $open->count(),
            'outstanding' => $totalOpen - $paidOpen,
            'paidPercent' => $totalOpen > 0 ? (int) round($paidOpen / $totalOpen * 100) : 100,
            'nextDue' => $nextDue,
            'dueDays' => $dueDays,
            'balance' => $ledger->balance((int) $customer->id),
            'recent' => BillingReceipt::where('customer_id', $customer->id)
                ->orderByDesc('id')
                ->limit(3)
                ->get(),
            'helpUrl' => $phone === null ? null : 'https://wa.me/'.$phone.'?text='.rawurlencode(
                'Halo admin, saya '.$customer->name.' ('.$customer->code.') butuh bantuan.'
            ),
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
