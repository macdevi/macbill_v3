<?php

namespace App\Http\Controllers;

use App\Models\CustomerRequest;
use App\Models\NetworkRouter;
use App\Services\CustomerPackageChange;
use App\Services\InvoicePeriod;
use App\Services\IsolationRouterReader;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class CustomerRequestController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,approved,closed,all'],
            'type' => ['nullable', 'in:package_change,complaint,billing'],
        ]);

        $status = $filters['status'] ?? 'pending';
        $type = $filters['type'] ?? null;

        $query = CustomerRequest::query()
            ->whereHas('customer')
            ->with(['customer.router', 'customer.wilayah', 'currentPackage', 'requestedPackage'])
            ->latest('id');

        if ($status === 'pending' || $status === 'approved') {
            $query->where('status', $status);
        } elseif ($status === 'closed') {
            $query->whereIn('status', ['done', 'rejected', 'cancelled']);
        }

        if ($type !== null) {
            $query->where('type', $type);
        }

        return view('requests.index', [
            'items' => $query->paginate(20)->withQueryString(),
            'status' => $status,
            'type' => $type,
            'counts' => [
                'pending' => CustomerRequest::whereHas('customer')->where('status', 'pending')->count(),
                'approved' => CustomerRequest::whereHas('customer')->where('status', 'approved')->count(),
            ],
            'today' => InvoicePeriod::today(),
        ]);
    }

    public function approve(Request $request, int $id): RedirectResponse
    {
        $item = $this->find($id);

        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d', 'after:'.InvoicePeriod::today()->toDateString()],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ], [
            'effective_from.required' => 'Isi tanggal paket baru berlaku.',
            'effective_from.date_format' => 'Format tanggal tidak valid.',
            'effective_from.after' => 'Tanggal berlaku minimal besok.',
            'admin_note.max' => 'Catatan maksimal 500 karakter.',
        ]);

        if ($item->type !== 'package_change' || $item->status !== 'pending') {
            return back()->withErrors(['request' => 'Permintaan ini sudah diproses atau bukan perubahan paket.']);
        }

        $customer = $item->customer()->first();
        $package = $item->requestedPackage()->first();

        if ($customer === null || $package === null) {
            return back()->withErrors(['request' => 'Pelanggan atau paket tujuan sudah tidak tersedia. Tolak permintaan ini.']);
        }

        if ((int) $customer->internet_package_id !== (int) $item->current_package_id) {
            return back()->withErrors(['request' => 'Paket pelanggan sudah berubah sejak permintaan diajukan. Tolak permintaan ini.']);
        }

        $error = CustomerPackageChange::validate($customer, $package);

        if ($error !== null) {
            return back()->withErrors(['request' => $error]);
        }

        $plan = CustomerPackageChange::networkPlan($customer, $package);

        if ($plan['error'] !== null) {
            return back()->withErrors(['request' => $plan['error']]);
        }

        $affected = CustomerRequest::whereKey($item->id)
            ->where('status', 'pending')
            ->update([
                'status' => 'approved',
                'effective_from' => $data['effective_from'],
                'admin_note' => $this->note($data['admin_note'] ?? null),
                'handled_by' => auth()->id(),
                'handled_at' => now(),
            ]);

        return back()->with(
            'status',
            $affected > 0
                ? 'Disetujui. Paket'.($plan['switch'] ? ' dan profil router' : '').' diterapkan otomatis pada '.$data['effective_from'].' pukul 00:30 WIB, setelah tagihan terbit.'
                : 'Permintaan sudah diproses oleh admin lain.'
        );
    }

    public function preview(int $id): RedirectResponse
    {
        $item = $this->find($id);
        $customer = $item->customer()->first();
        $package = $item->requestedPackage()->first();

        if ($item->type !== 'package_change' || $customer === null || $package === null) {
            return back()->withErrors(['request' => 'Permintaan ini tidak dapat diperiksa.']);
        }

        $plan = CustomerPackageChange::networkPlan($customer, $package);

        if ($plan['error'] !== null) {
            return back()->withErrors(['request' => $plan['error']]);
        }

        if (! $plan['switch']) {
            return back()->with('status', 'Tidak ada perubahan profil di router untuk paket ini. Hanya data billing yang berubah.');
        }

        /** @var NetworkRouter|null $router */
        $router = $customer->router()->first();

        if ($router === null) {
            return back()->withErrors(['request' => 'Router pelanggan tidak ditemukan.']);
        }

        try {
            $profile = app(IsolationRouterReader::class)->profileOf($router, (string) $customer->pppoe_username);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['request' => 'Router tidak dapat dibaca saat ini. Coba lagi nanti.']);
        }

        if ($profile === $plan['from']) {
            return back()->with(
                'status',
                "Router {$router->name}: akun memakai profil '{$profile}' (sesuai). Saat diterapkan diganti ke '{$plan['to']}' dan sesi PPPoE aktif diputus singkat."
            );
        }

        if ($profile === $plan['to']) {
            return back()->with(
                'status',
                "Router {$router->name}: akun sudah memakai profil '{$profile}'. Saat diterapkan hanya data billing yang disamakan."
            );
        }

        return back()->withErrors([
            'request' => "Profil akun di router ('{$profile}') berbeda dari profil normal paket saat ini ('{$plan['from']}'). Penerapan otomatis akan ditunda sampai sesuai.",
        ]);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $item = $this->find($id);
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:500']]);

        $affected = CustomerRequest::whereKey($item->id)
            ->where('type', 'package_change')
            ->where('status', 'pending')
            ->update([
                'status' => 'rejected',
                'admin_note' => $this->note($data['admin_note'] ?? null),
                'handled_by' => auth()->id(),
                'handled_at' => now(),
            ]);

        return back()->with('status', $affected > 0 ? 'Permintaan ditolak.' : 'Permintaan sudah diproses.');
    }

    public function complete(Request $request, int $id): RedirectResponse
    {
        $item = $this->find($id);
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:500']]);

        $affected = CustomerRequest::whereKey($item->id)
            ->whereIn('type', ['complaint', 'billing'])
            ->where('status', 'pending')
            ->update([
                'status' => 'done',
                'admin_note' => $this->note($data['admin_note'] ?? null),
                'handled_by' => auth()->id(),
                'handled_at' => now(),
            ]);

        return back()->with('status', $affected > 0 ? 'Ditandai selesai.' : 'Permintaan sudah diproses.');
    }

    public function unschedule(int $id): RedirectResponse
    {
        $item = $this->find($id);

        $affected = CustomerRequest::whereKey($item->id)
            ->where('type', 'package_change')
            ->where('status', 'approved')
            ->update([
                'status' => 'cancelled',
                'handled_by' => auth()->id(),
                'handled_at' => now(),
            ]);

        return back()->with(
            'status',
            $affected > 0 ? 'Jadwal perubahan paket dibatalkan.' : 'Permintaan sudah diterapkan atau diproses.'
        );
    }

    private function find(int $id): CustomerRequest
    {
        return CustomerRequest::query()->whereHas('customer')->findOrFail($id);
    }

    private function note(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }
}
