<?php

namespace App\Http\Controllers;

use App\Models\BillingSetting;
use App\Models\TripayPayment;
use App\Services\PaymentSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ManualPaymentSettingController extends Controller
{
    /**
     * Halaman Pengaturan yang sama; form Manual disisipkan ke dalam kartu
     * Integrasi pembayaran dan tampil saat gateway Manual dipilih.
     */
    public function page(): Response
    {
        $settings = BillingSetting::current();

        $html = view('billing-settings.index', ['settings' => $settings])->render();

        $extra = view('billing-settings.partials.manual-payment', [
            'settings' => $settings,
            'manual' => PaymentSettings::manual(),
        ])->render();

        $at = strripos($html, '</main>');

        $html = $at === false
            ? $html.$extra
            : substr($html, 0, $at).$extra.substr($html, $at);

        return response($html)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'manual_bank_name' => ['required', 'string', 'max:60'],
            'manual_account_number' => ['required', 'string', 'max:40', 'regex:/^[0-9][0-9 .\-]*$/'],
            'manual_account_holder' => ['required', 'string', 'max:100'],
            'manual_admin_whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+ \-]*$/'],
            'qris' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'remove_qris' => ['nullable', 'boolean'],
        ], [
            'manual_bank_name.required' => 'Isi nama bank.',
            'manual_account_number.required' => 'Isi nomor rekening.',
            'manual_account_number.regex' => 'Nomor rekening hanya boleh berisi angka.',
            'manual_account_holder.required' => 'Isi nama pemilik rekening.',
            'manual_admin_whatsapp.regex' => 'Nomor WhatsApp hanya boleh berisi angka.',
            'qris.mimes' => 'Gunakan gambar PNG, JPG, atau WebP.',
            'qris.max' => 'Ukuran gambar QRIS maksimal 2 MB.',
            'qris.uploaded' => 'Unggahan gagal. Pastikan ukuran gambar maksimal 2 MB.',
        ]);

        if (
            PaymentSettings::gateway() !== 'manual'
            && TripayPayment::where('status', TripayPayment::PENDING)->exists()
        ) {
            throw ValidationException::withMessages([
                'payment_gateway' => 'Masih ada pembayaran pelanggan yang menunggu. Tunggu selesai atau kedaluwarsa sebelum beralih ke Manual.',
            ]);
        }

        $settings = BillingSetting::current();

        $attributes = [
            'payment_gateway' => 'manual',
            'manual_bank_name' => trim($data['manual_bank_name']),
            'manual_account_number' => trim($data['manual_account_number']),
            'manual_account_holder' => trim($data['manual_account_holder']),
            'manual_admin_whatsapp' => filled($data['manual_admin_whatsapp'] ?? null)
                ? trim($data['manual_admin_whatsapp'])
                : null,
        ];

        $old = trim((string) $settings->getAttribute('manual_qris_path'));

        if ($request->hasFile('qris')) {
            $file = $request->file('qris');
            $name = 'qris-'.now()->format('YmdHis').'.'.($file->extension() ?: 'png');

            Storage::disk('local')->putFileAs('payment', $file, $name);

            $attributes['manual_qris_path'] = 'payment/'.$name;
        } elseif ($request->boolean('remove_qris')) {
            $attributes['manual_qris_path'] = null;
        }

        $settings->forceFill($attributes)->save();

        if (
            array_key_exists('manual_qris_path', $attributes)
            && $old !== ''
            && $old !== $attributes['manual_qris_path']
        ) {
            Storage::disk('local')->delete($old);
        }

        return redirect()->route('billing-settings.index')
            ->with('status', 'Gateway Manual aktif. Pelanggan langsung melihat rekening dan QRIS ini di portal.');
    }

    public function qris(): BinaryFileResponse
    {
        $manual = PaymentSettings::manual();

        abort_unless($manual['has_qris'], 404);

        return response()->file(
            Storage::disk('local')->path($manual['qris_path']),
            ['Cache-Control' => 'private, no-store']
        );
    }
}
