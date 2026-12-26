<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerRequest;
use App\Services\CustomerPackageChange;
use App\Services\OfferedPackages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalPackageController extends Controller
{
    public function index(Request $request): View
    {
        $customer = $this->customer($request);
        $customer->loadMissing('package');

        $requests = CustomerRequest::with(['currentPackage', 'requestedPackage'])
            ->where('customer_id', $customer->id)
            ->where('type', 'package_change')
            ->latest()
            ->limit(5)
            ->get();

        return view('portal.packages', [
            'customer' => $customer,
            'current' => $customer->package,
            'offers' => OfferedPackages::forCustomer($customer),
            'active' => $requests->first(fn (CustomerRequest $item) => in_array($item->status, ['pending', 'approved'], true)),
            'nextDate' => CustomerPackageChange::nextEffectiveDate($customer),
            'locked' => $customer->billingPause()->exists(),
            'history' => $requests,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = $this->customer($request);

        $data = $request->validate([
            'package_id' => ['required', 'integer'],
        ], [
            'package_id.required' => 'Pilih paket terlebih dahulu.',
            'package_id.integer' => 'Paket tidak valid.',
        ]);

        if ($customer->billingPause()->exists()) {
            return back()->withErrors([
                'package_id' => 'Layanan sedang diisolir. Selesaikan tagihan atau hubungi admin sebelum mengubah paket.',
            ]);
        }

        $package = OfferedPackages::forCustomer($customer)
            ->firstWhere('id', (int) $data['package_id']);

        if ($package === null) {
            return back()->withErrors(['package_id' => 'Paket ini tidak tersedia untuk layanan Anda.']);
        }

        $created = DB::transaction(function () use ($customer, $package): bool {
            Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->value('id');

            $exists = CustomerRequest::where('customer_id', $customer->id)
                ->where('type', 'package_change')
                ->whereIn('status', ['pending', 'approved'])
                ->exists();

            if ($exists) {
                return false;
            }

            CustomerRequest::create([
                'customer_id' => $customer->id,
                'type' => 'package_change',
                'status' => 'pending',
                'current_package_id' => $customer->internet_package_id,
                'requested_package_id' => $package->id,
            ]);

            return true;
        });

        if (! $created) {
            return back()->withErrors([
                'package_id' => 'Anda masih punya permintaan perubahan paket yang belum selesai diproses.',
            ]);
        }

        return redirect()->route('portal.packages')->with(
            'status',
            'Permintaan dikirim ke admin. Perubahan berlaku mulai periode tagihan berikutnya setelah disetujui.'
        );
    }

    public function cancel(Request $request, int $id): RedirectResponse
    {
        $customer = $this->customer($request);

        $affected = CustomerRequest::whereKey($id)
            ->where('customer_id', $customer->id)
            ->where('type', 'package_change')
            ->where('status', 'pending')
            ->update(['status' => 'cancelled', 'handled_at' => now()]);

        return redirect()->route('portal.packages')->with(
            'status',
            $affected > 0 ? 'Permintaan dibatalkan.' : 'Permintaan tidak ditemukan atau sudah diproses.'
        );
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
