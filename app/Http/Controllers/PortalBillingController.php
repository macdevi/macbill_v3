<?php

namespace App\Http\Controllers;

use App\Concerns\ResolvesPortalCustomer;
use App\Models\BillingBalanceEntry;
use App\Models\BillingReceipt;
use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\Invoice;
use App\Services\ReceiptText;
use App\Services\WhatsAppMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PortalBillingController extends Controller
{
    use ResolvesPortalCustomer;

    public function invoices(Request $request): View
    {
        $customer = $this->portalCustomer($request);

        return view('portal.invoices', [
            'customer' => $customer,
            'invoices' => Invoice::where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'partial'])
                ->orderBy('due_on')
                ->orderByDesc('id')
                ->limit(36)
                ->get(),
        ]);
    }

    public function history(Request $request): View
    {
        $customer = $this->portalCustomer($request);

        return view('portal.history', [
            'customer' => $customer,
            'receipts' => BillingReceipt::where('customer_id', $customer->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
            'balanceUses' => BillingBalanceEntry::where('customer_id', $customer->id)
                ->where('type', 'use')
                ->where('status', 'active')
                ->with('invoice:id,number')
                ->orderByDesc('id')
                ->limit(50)
                ->get(),
        ]);
    }

    public function receipt(Request $request, int $id): View
    {
        $customer = $this->portalCustomer($request);

        $receipt = BillingReceipt::where('customer_id', $customer->id)
            ->whereKey($id)
            ->firstOrFail();

        $nota = ReceiptText::build($receipt, BillingSetting::current()->receipt_template);

        return view('portal.receipt', [
            'customer' => $customer,
            'receipt' => $receipt,
            'text' => $nota['text'],
            'proofUrl' => self::proofUrl($request, $nota['text']),
        ]);
    }

    /**
     * Tautan wa.me ke WhatsApp admin wilayah pelanggan (null jika belum diisi).
     */
    public static function proofUrl(Request $request, string $text): ?string
    {
        $customer = $request->attributes->get('portal_customer');

        if (! $customer instanceof Customer) {
            return null;
        }

        $phone = WhatsAppMessage::phone(
            (string) data_get($customer->wilayah, 'admin_whatsapp')
        );

        if ($phone === null) {
            return null;
        }

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(
            "Bukti pembayaran dari pelanggan:\n\n".$text
        );
    }
}
