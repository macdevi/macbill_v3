<?php

namespace App\Http\Controllers;

use App\Models\BillingReceipt;
use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Models\Invoice;
use App\Models\NetworkRouter;
use App\Models\OltOnu;
use App\Services\BillingLedger;
use App\Services\CustomerConnectionMonitor;
use App\Services\CustomerPricing;
use App\Services\CustomerUsageMeter;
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
        $customer->loadMissing('package');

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

        $packageName = (string) (data_get($customer->package, 'name') ?? '-');

        $connection = $this->connection($customer);
        $monthly = $this->monthly($customer);

        $service = $customer->billingPause()->exists()
            ? ['label' => 'Diisolir', 'tone' => 'bad', 'note' => 'Hubungi admin']
            : ['label' => 'Aktif', 'tone' => 'ok', 'note' => 'Paket '.$packageName];

        return view('portal.home', [
            'customer' => $customer,
            'packageName' => $packageName,
            'openCount' => $open->count(),
            'outstanding' => $totalOpen - $paidOpen,
            'paidPercent' => $totalOpen > 0 ? (int) round($paidOpen / $totalOpen * 100) : 100,
            'nextDue' => $nextDue,
            'dueDays' => $dueDays,
            'balance' => $ledger->balance((int) $customer->id),
            'connection' => $connection,
            'service' => $service,
            'monthly' => $monthly,
            'usage' => app(CustomerUsageMeter::class)->summary($customer),
            'recent' => BillingReceipt::where('customer_id', $customer->id)
                ->orderByDesc('id')
                ->limit(3)
                ->get(),
        ]);
    }

    public function help(Request $request): View
    {
        $customer = $this->customer($request);
        $customer->loadMissing('wilayah');

        $phone = WhatsAppMessage::phone((string) data_get($customer->wilayah, 'admin_whatsapp'));

        return view('portal.help', [
            'customer' => $customer,
            'areaName' => (string) (data_get($customer->wilayah, 'name') ?? ''),
            'requests' => CustomerRequest::where('customer_id', $customer->id)
                ->whereIn('type', ['complaint', 'billing'])
                ->latest()
                ->limit(5)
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

    /**
     * @return array{label: string, tone: string, note: ?string}
     */
    private function connection(Customer $customer): array
    {
        $customer->loadMissing('router');

        $router = $customer->router;

        if ($customer->service_type === 'pppoe' && $router instanceof NetworkRouter) {
            $snapshot = app(CustomerConnectionMonitor::class)->snapshot($router);
            $state = CustomerConnectionMonitor::state(
                $snapshot['available'],
                $snapshot['sessions'],
                $customer->pppoe_username
            );

            if ($state !== 'unknown') {
                return [
                    'label' => $state === 'online' ? 'Online' : 'Offline',
                    'tone' => $state === 'online' ? 'ok' : 'bad',
                    'note' => null,
                ];
            }
        }

        $onu = OltOnu::where('customer_id', $customer->id)->first(['status_code', 'synced_at']);

        $result = match (true) {
            $onu === null => ['label' => 'Tidak tersedia', 'tone' => 'muted'],
            $onu->status_code === OltOnu::STATUS_ONLINE => ['label' => 'Online', 'tone' => 'ok'],
            $onu->status_code === OltOnu::STATUS_OFFLINE => ['label' => 'Offline', 'tone' => 'bad'],
            default => ['label' => 'Tidak diketahui', 'tone' => 'muted'],
        };
        $result['note'] = $onu?->synced_at !== null
            ? 'Diperbarui '.CarbonImmutable::parse($onu->synced_at)->timezone(InvoicePeriod::TZ)->format('H:i')
            : null;

        return $result;
    }

    /**
     * @return array{total: int, tax: int, discount: int, packagePrice: int}
     */
    private function monthly(Customer $customer): array
    {
        $pricing = CustomerPricing::forCustomer($customer, BillingSetting::current());
        $packagePrice = (int) data_get($customer->package, 'monthly_price');

        return [
            'total' => (int) $pricing['total'],
            'tax' => (int) $pricing['tax'],
            'discount' => $customer->price_mode === 'custom'
                ? max($packagePrice - (int) $customer->custom_monthly_price, 0)
                : 0,
            'packagePrice' => $packagePrice,
        ];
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
