<?php

namespace App\Http\Controllers;

use App\Models\BillingReceipt;
use App\Models\BillingSetting;
use App\Models\Customer;
use App\Models\CustomerNetworkAction;
use App\Models\InternetPackage;
use App\Models\NetworkRouter;
use App\Models\Scopes\WilayahScope;
use App\Models\Wilayah;
use App\Services\CustomerProvisioning;
use App\Services\InstallationCancellationService;
use App\Services\InstallationLedger;
use App\Services\InvoicePeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PasangBaruController extends Controller
{
    private const SENSITIVE = ['pppoe_password', '_token', '_method'];

    public function index(Request $request, InstallationCancellationService $cancellations): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = trim((string) ($filters['q'] ?? ''));

        $provisioned = CustomerNetworkAction::where('kind', 'provision')
            ->select('customer_id');

        $customers = Customer::withTrashed()
            ->where(function ($query) use ($provisioned) {
                $query->whereIn('id', $provisioned)
                    ->orWhere('service_status', 'pending');
            })
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.addcslashes($q, '%_\\').'%';

                $query->where(function ($inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhere('pppoe_username', 'like', $like)
                        ->orWhere('deleted_username', 'like', $like);
                });
            })
            ->with(['router', 'package'])
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $ids = $customers->pluck('id');

        $actions = $ids->isEmpty() ? collect() : CustomerNetworkAction::where('kind', 'provision')
            ->whereIn('customer_id', $ids)->orderBy('id')->get()
            ->groupBy('customer_id')->map->last();

        $open = $ids->isEmpty() ? collect() : CustomerNetworkAction::whereIn('open_customer_id', $ids)
            ->pluck('status', 'open_customer_id');

        $receipts = $ids->isEmpty() ? collect() : BillingReceipt::where('kind', 'installation')
            ->whereIn('customer_id', $ids)->orderBy('id')->get()
            ->groupBy('customer_id')->map->last();

        $cancelable = [];

        foreach ($customers as $listed) {
            if (! $listed->trashed()) {
                $cancelable[$listed->id] = $cancellations->inspect($listed);
            }
        }

        return response()->view('pasang-baru.index', [
            'customers' => $customers,
            'actions' => $actions,
            'open' => $open,
            'receipts' => $receipts,
            'cancelable' => $cancelable,
            'q' => $q,
        ] + $this->formData())->header('Cache-Control', 'private, no-store');
    }

    public function create()
    {
        return redirect()->route('pasang-baru.index', ['baru' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $allowed = WilayahScope::allowedIds();

        $wilayah = Wilayah::when(
            $allowed !== null,
            fn ($q) => $q->whereIn('id', $allowed)
        )->orderBy('id')->get();

        $routerWilayah = DB::table('network_router_wilayah')->get()
            ->groupBy('network_router_id')
            ->map(fn ($rows) => $rows->pluck('wilayah_id')
                ->map(fn ($v) => (int) $v)->values())
            ->all();

        $routers = NetworkRouter::orderBy('id')->get();

        $packages = InternetPackage::where('is_active', true)
            ->where('service_type', 'pppoe')
            ->with('routers')->orderBy('id')->get();

        $packageRouters = $packages->mapWithKeys(fn ($p) => [
            $p->id => $p->routers->pluck('id')->map(fn ($v) => (int) $v)->values(),
        ])->all();

        return [
            'wilayah' => $wilayah,
            'routers' => $routers,
            'packages' => $packages,
            'defaultInvoiceDay' => BillingSetting::current()->default_invoice_day,
            'today' => InvoicePeriod::today()->format('Y-m-d'),
            'config' => [
                'enforced' => WilayahScope::enforced(),
                'routerWilayah' => $routerWilayah,
                'packageRouters' => $packageRouters,
            ],
        ];
    }

    public function store(
        Request $request,
        CustomerProvisioning $provisioning,
        InstallationLedger $installations
    ) {
        $validator = Validator::make($request->all(), [
            'request_key' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:5000'],
            'wilayah_id' => ['required', 'integer', 'exists:wilayah,id'],
            'network_router_id' => ['required', 'integer', 'exists:network_routers,id'],
            'internet_package_id' => ['required', 'integer', 'exists:internet_packages,id'],
            'pppoe_username' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'pppoe_password' => ['required', 'string', 'min:4', 'max:128'],
            'started_at' => ['required', 'date_format:Y-m-d'],
            'invoice_day' => ['nullable', 'integer', 'between:1,31'],
            'price_mode' => ['required', 'in:package,custom'],
            'custom_monthly_price' => ['nullable', 'required_if:price_mode,custom', 'integer', 'min:0', 'max:1000000000'],
            'tax_enabled' => ['required', 'boolean'],
            'first_billing_mode' => ['required', 'in:prorata,full,skip'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'install_fee' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'install_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'install_cost_note' => ['nullable', 'string', 'max:200'],
            'install_method' => ['nullable', 'in:cash,transfer'],
            'install_reference' => ['nullable', 'string', 'max:120'],
        ], [
            'pppoe_username.regex' => 'Username hanya boleh huruf, angka, titik, garis bawah, @, dan tanda hubung.',
            'install_fee.integer' => 'Biaya pemasangan harus berupa angka rupiah tanpa titik atau koma.',
            'install_cost.integer' => 'Modal perangkat harus berupa angka rupiah tanpa titik atau koma.',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)
                ->withInput($request->except(self::SENSITIVE));
        }

        $data = $validator->validated();

        try {
            [$customer, $receipt] = DB::transaction(
                function () use ($provisioning, $installations, $data, $request) {
                    $customer = $provisioning->register($data);

                    return [
                        $customer,
                        $installations->record($customer, $request->user(), $data),
                    ];
                }
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())
                ->withInput($request->except(self::SENSITIVE));
        }

        $response = $this->run($provisioning, $customer, $request, $data['request_key']);

        return $receipt ? $response->with('nota_receipt', $receipt->id) : $response;
    }

    public function activate(
        Request $request,
        Customer $customer,
        CustomerProvisioning $provisioning
    ) {
        $data = $request->validate(['request_key' => ['required', 'uuid']]);

        return $this->run($provisioning, $customer, $request, $data['request_key']);
    }

    public function cancel(
        Request $request,
        Customer $customer,
        InstallationCancellationService $cancellation
    ): RedirectResponse {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'refund_amount' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'device_value' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'confirm_username' => ['required', 'string', 'max:100'],
        ]);

        $name = $customer->name;
        $back = redirect()->route('pasang-baru.index');

        try {
            $status = $cancellation->cancel($customer, $request->user(), $data);
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        return match ($status) {
            'succeeded' => $back->with(
                'status',
                'Pemasangan '.$name.' dibatalkan. Pelanggan dihapus dan entri pembalik keuangan dicatat.'
            ),
            'rejected' => $back->with(
                'warning',
                'Tidak dibatalkan: router menolak atau tidak dapat dihubungi. Tidak ada yang berubah.'
            ),
            default => $back->with(
                'warning',
                'Hasil di router untuk '.$name.' belum dapat dipastikan. Jangan coba lagi. Periksa akun PPPoE di MikroTik terlebih dahulu.'
            ),
        };
    }

    private function run(
        CustomerProvisioning $provisioning,
        Customer $customer,
        Request $request,
        string $key
    ) {
        try {
            $action = $provisioning->activate($customer->id, $request->user(), $key);
        } catch (ValidationException $e) {
            return redirect()->route('pasang-baru.index')->withErrors($e->errors());
        }

        $back = redirect()->route('pasang-baru.index');

        return match ($action->status) {
            'succeeded' => $back->with(
                'status',
                'Pelanggan '.$customer->name.' terdaftar dan akun PPPoE berhasil dibuat di router.'
            ),
            'rejected' => $back->with(
                'warning',
                'Pelanggan '.$customer->name.' tersimpan dengan status Menunggu aktivasi, tetapi router menolak atau tidak dapat dihubungi. Tidak ada akun yang dibuat. Periksa router, username, dan profil, lalu coba aktifkan lagi dari daftar di bawah.'
            ),
            default => $back->with(
                'warning',
                'Hasil di router untuk '.$customer->name.' belum dapat dipastikan. Jangan coba lagi. Periksa akun PPPoE di MikroTik terlebih dahulu.'
            ),
        };
    }
}
