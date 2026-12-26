<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PortalRequestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $customer = $request->attributes->get('portal_customer');

        if (! $customer instanceof Customer) {
            abort(403);
        }

        $data = $request->validate([
            'type' => ['required', 'in:complaint,billing'],
            'message' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'type.required' => 'Pilih jenis pesan.',
            'type.in' => 'Jenis pesan tidak valid.',
            'message.required' => 'Tulis pesan Anda.',
            'message.min' => 'Pesan minimal 10 karakter.',
            'message.max' => 'Pesan maksimal 1000 karakter.',
        ]);

        $open = CustomerRequest::where('customer_id', $customer->id)
            ->whereIn('type', ['complaint', 'billing'])
            ->where('status', 'pending')
            ->count();

        if ($open >= 3) {
            return back()->withInput()->withErrors([
                'message' => 'Masih ada 3 pesan yang menunggu tanggapan admin. Tunggu hingga diproses.',
            ]);
        }

        CustomerRequest::create([
            'customer_id' => $customer->id,
            'type' => $data['type'],
            'status' => 'pending',
            'message' => trim($data['message']),
        ]);

        return redirect()->route('portal.help')->with(
            'status',
            'Pesan terkirim ke admin. Statusnya bisa Anda lihat di bawah.'
        );
    }
}
