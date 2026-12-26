<?php

namespace App\Http\Controllers;

use App\Concerns\ResolvesPortalCustomer;
use App\Models\BillingReceipt;
use App\Models\BillingSetting;
use App\Models\Invoice;
use App\Models\TripayPayment;
use App\Services\BillingLedger;
use App\Services\MidtransPayments;
use App\Services\PaymentGateway;
use App\Services\ReceiptText;
use App\Services\TripayPayments;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class PortalPaymentController extends Controller
{
    use ResolvesPortalCustomer;

    public function create(Request $request, BillingLedger $ledger): View
    {
        $customer = $this->portalCustomer($request);
        $payments = PaymentGateway::service();

        $open = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->orderBy('issued_on')
            ->orderBy('id')
            ->get();

        return view('portal.pay', [
            'customer' => $customer,
            'open' => $open,
            'outstanding' => (int) $open->sum(
                fn (Invoice $invoice) => (int) $invoice->total - (int) $invoice->paid_amount
            ),
            'balance' => $ledger->balance((int) $customer->id),
            'channels' => $payments->channels(),
            'pending' => TripayPayment::where('customer_id', $customer->id)
                ->whereNotNull('open_customer_id')
                ->where('status', TripayPayment::PENDING)
                ->latest('id')
                ->first(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->portalCustomer($request);
        $payments = PaymentGateway::service();

        $request->merge([
            'amount' => preg_replace('/\D+/', '', (string) $request->input('amount')),
        ]);

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'channel' => ['required', Rule::in(array_keys($payments->channels()))],
            'priority_id' => ['nullable', 'integer'],
        ], [
            'amount.required' => 'Nominal wajib diisi.',
            'amount.integer' => 'Nominal harus berupa angka.',
            'amount.min' => 'Nominal minimal Rp1.',
            'channel.required' => 'Pilih metode pembayaran.',
            'channel.in' => 'Metode pembayaran tidak tersedia.',
        ]);

        $outstanding = (int) Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'partial'])
            ->get()
            ->sum(fn (Invoice $invoice) => (int) $invoice->total - (int) $invoice->paid_amount);

        $kind = $outstanding > 0 ? 'payment' : 'deposit';

        $priority = $kind === 'payment' && ! empty($data['priority_id'])
            ? [(int) $data['priority_id']]
            : [];

        $payment = $payments->create(
            $customer,
            $kind,
            (int) $data['amount'],
            $data['channel'],
            $priority
        );

        return redirect()->route('portal.payments.show', $payment->id);
    }

    public function show(Request $request, int $id): View
    {
        $customer = $this->portalCustomer($request);

        $payment = TripayPayment::where('customer_id', $customer->id)
            ->whereKey($id)
            ->firstOrFail();

        $payment = $this->gatewayService($payment)->refresh($payment);

        $text = null;

        if ($payment->receipt_id !== null) {
            $receipt = BillingReceipt::where('customer_id', $customer->id)
                ->whereKey($payment->receipt_id)
                ->first();

            if ($receipt !== null) {
                $text = ReceiptText::build(
                    $receipt, BillingSetting::current()->receipt_template
                )['text'];
            }
        }

        $label = (string) data_get(
            PaymentGateway::service()->channels(),
            $payment->method_code.'.label',
            $payment->method_code
        );

        return view('portal.payment', [
            'customer' => $customer,
            'payment' => $payment,
            'channelLabel' => $label,
            'proofUrl' => $text !== null ? PortalBillingController::proofUrl($request, $text) : null,
        ]);
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $customer = $this->portalCustomer($request);

        $payment = TripayPayment::where('customer_id', $customer->id)
            ->whereKey($id)
            ->firstOrFail();

        $payment = $this->gatewayService($payment)->refresh($payment);

        return response()->json(['status' => $payment->status])
            ->header('Cache-Control', 'private, no-store');
    }

    public function qr(Request $request, int $id): Response
    {
        $customer = $this->portalCustomer($request);

        $payment = TripayPayment::where('customer_id', $customer->id)
            ->whereKey($id)
            ->firstOrFail();

        abort_unless($payment->status === TripayPayment::PENDING && filled($payment->qr_url), 404);

        $res = Http::timeout(10)->get((string) $payment->qr_url);
        abort_unless($res->successful(), 502);

        $type = (string) $res->header('Content-Type');

        return response($res->body(), 200, [
            'Content-Type' => str_starts_with($type, 'image/') ? $type : 'image/png',
            'Content-Disposition' => 'attachment; filename="QRIS-pembayaran-'.$payment->id.'.png"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $customer = $this->portalCustomer($request);

        $payment = TripayPayment::where('customer_id', $customer->id)
            ->whereKey($id)
            ->firstOrFail();

        $payment = $this->gatewayService($payment)->cancel($payment);

        if ($payment->status === TripayPayment::PAID) {
            return redirect()->route('portal.payments.show', $payment->id);
        }

        $change = $request->input('next') === 'change';

        $redirect = redirect()->route('portal.pay')->with(
            'pay_notice',
            $change
                ? 'Pembayaran sebelumnya dibatalkan. Silakan pilih metode lain.'
                : 'Pembayaran dibatalkan.'
        );

        return $change
            ? $redirect->withInput(['amount' => number_format((int) $payment->amount, 0, ',', '.')])
            : $redirect;
    }

    private function gatewayService(TripayPayment $payment): TripayPayments
    {
        return $payment->gateway === 'midtrans'
            ? app(MidtransPayments::class)
            : app(TripayPayments::class);
    }
}
