<?php

namespace App\Http\Controllers;

use App\Models\BillingSetting;
use App\Models\TripayPayment;
use App\Services\FaviconMaker;
use App\Services\LoginScreen;
use App\Services\Midtrans\MidtransClient;
use App\Services\PaymentSettings;
use App\Services\ReceiptText;
use App\Services\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BillingSettingController extends Controller
{
    public function index()
    {
        return response()->view('billing-settings.index', [
            'settings' => BillingSetting::current(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'default_invoice_day' => ['required', 'integer', 'between:1,31'],
            'isolation_mode' => ['required', 'in:manual'],
            'tax_name' => ['required', 'string', 'max:50'],
            'tax_rate' => ['required', 'regex:/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D', 'numeric', 'between:0,100'],
            'tax_mode' => ['required', 'in:include,exclude'],
            'default_tax_enabled' => ['required', 'boolean'],
            'due_grace_days' => ['required', 'integer', 'between:0,60'],
            'wa_template' => ['nullable', 'string', 'max:1500'],
            'receipt_template' => ['nullable', 'string', 'max:2000'],
        ], [
            'default_due_day.required' => 'Pilih tanggal jatuh tempo bawaan.',
            'default_due_day.integer' => 'Tanggal jatuh tempo harus berupa angka.',
            'default_due_day.between' => 'Tanggal jatuh tempo harus antara 1 sampai 31.',
            'isolation_mode.in' => 'Isolir otomatis belum tersedia. Gunakan mode Manual.',
        ]);

        $rateParts = explode('.', (string) $data['tax_rate']);
        $rateBps = ((int) $rateParts[0] * 100)
            + (int) str_pad($rateParts[1] ?? '', 2, '0');

        $allowedMarkers = array_map(
            fn ($marker) => trim($marker, '{}'),
            WhatsAppMessage::PLACEHOLDERS
        );
        preg_match_all('/\{([a-z_]+)\}/', (string) ($data['wa_template'] ?? ''), $found);
        $unknown = array_values(array_diff($found[1], $allowedMarkers));
        if ($unknown) {
            throw ValidationException::withMessages([
                'wa_template' => 'Penanda tidak dikenal: {'.implode('}, {', $unknown).'}',
            ]);
        }

        $receiptMarkers = array_map(
            fn ($marker) => trim($marker, '{}'),
            ReceiptText::PLACEHOLDERS
        );
        preg_match_all('/\{([a-z_]+)\}/', (string) ($data['receipt_template'] ?? ''), $receiptFound);
        $receiptUnknown = array_values(array_diff($receiptFound[1], $receiptMarkers));
        if ($receiptUnknown) {
            throw ValidationException::withMessages([
                'receipt_template' => 'Penanda nota tidak dikenal: {'.implode('}, {', $receiptUnknown).'}',
            ]);
        }

        $settings = BillingSetting::current();
        $settings->fill([
            'default_due_day' => $data['default_invoice_day'],
            'default_invoice_day' => $data['default_invoice_day'],
            'missing_day_policy' => 'last_day',
            'due_change_scope' => 'future_invoices',
            'isolation_mode' => 'manual',
            'tax_name' => $data['tax_name'],
            'tax_rate_bps' => $rateBps,
            'tax_mode' => $data['tax_mode'],
            'default_tax_enabled' => (bool) $data['default_tax_enabled'],
            'due_grace_days' => (int) $data['due_grace_days'],
            'wa_template' => filled($data['wa_template'] ?? null) ? trim($data['wa_template']) : null,
            'receipt_template' => filled($data['receipt_template'] ?? null) ? trim($data['receipt_template']) : null,
        ])->save();

        return redirect()->route('billing-settings.index')
            ->with('status', 'Pengaturan disimpan. Tidak ada tagihan lama atau konfigurasi MikroTik yang diubah.');
    }

    public function updateLoginScreen(Request $request): RedirectResponse
    {
        $settings = BillingSetting::current();

        if ($request->has('reset')) {
            $settings->forceFill(['login_screen' => null])->save();

            return redirect()->route('billing-settings.index')
                ->with('status', 'Tampilan login dikembalikan ke bawaan.');
        }

        $line = ['required', 'string', 'regex:/^[^\r\n]*$/'];

        $data = $request->validate([
            'login_headline' => [...$line, 'max:100'],
            'login_tagline' => [...$line, 'max:80'],
            'login_points' => ['required', 'string', 'max:400'],
            'login_form_title' => [...$line, 'max:40'],
            'login_message' => [...$line, 'max:100'],
            'login_accent' => ['required', Rule::in(array_keys(LoginScreen::ACCENTS))],
        ], [
            'login_headline.regex' => 'Judul utama harus satu baris.',
            'login_tagline.regex' => 'Tagline harus satu baris.',
            'login_form_title.regex' => 'Judul form harus satu baris.',
            'login_message.regex' => 'Pesan sebelum login harus satu baris.',
            'login_accent.in' => 'Warna aksen tidak valid.',
        ]);

        $points = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', $data['login_points']) ?: []),
            fn ($point) => $point !== ''
        ));

        if ($points === [] || count($points) > 4) {
            throw ValidationException::withMessages([
                'login_points' => 'Isi 1 sampai 4 poin, satu poin per baris.',
            ]);
        }

        foreach ($points as $point) {
            if (mb_strlen($point) > 60) {
                throw ValidationException::withMessages([
                    'login_points' => 'Setiap poin maksimal 60 karakter.',
                ]);
            }
        }

        $allowed = array_map(fn ($marker) => trim($marker, '{}'), LoginScreen::PLACEHOLDERS);

        foreach (['login_headline', 'login_tagline', 'login_points', 'login_form_title', 'login_message'] as $field) {
            preg_match_all('/\{([a-z_]+)\}/', (string) $data[$field], $found);
            $unknown = array_values(array_diff($found[1], $allowed));

            if ($unknown) {
                throw ValidationException::withMessages([
                    $field => 'Penanda tidak dikenal: {'.implode('}, {', $unknown).'}',
                ]);
            }
        }

        $settings->forceFill(['login_screen' => [
            'headline' => trim($data['login_headline']),
            'tagline' => trim($data['login_tagline']),
            'points' => $points,
            'form_title' => trim($data['login_form_title']),
            'message' => trim($data['login_message']),
            'accent' => $data['login_accent'],
        ]])->save();

        return redirect()->route('billing-settings.index')
            ->with('status', 'Tampilan login disimpan.');
    }

    public function updateFavicon(Request $request): RedirectResponse
    {
        if ($request->has('reset')) {
            FaviconMaker::reset();

            return redirect()->route('billing-settings.index')
                ->with('status', 'Ikon situs dikembalikan ke bawaan.');
        }

        $request->validate([
            'favicon' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'fit' => ['nullable', 'in:contain,cover'],
            'zoom' => ['nullable', 'numeric', 'between:0.5,3'],
            'shift_x' => ['nullable', 'numeric', 'between:-50,50'],
            'shift_y' => ['nullable', 'numeric', 'between:-50,50'],
            'bg' => ['nullable', 'in:transparent,white'],
        ], [
            'favicon.required' => 'Pilih gambar terlebih dahulu.',
            'favicon.file' => 'Berkas gambar tidak valid.',
            'favicon.mimes' => 'Gunakan gambar PNG, JPG, atau WebP.',
            'favicon.max' => 'Ukuran gambar maksimal 1 MB.',
            'favicon.uploaded' => 'Unggahan gagal. Pastikan ukuran gambar maksimal 1 MB.',
        ]);

        try {
            FaviconMaker::store(
                $request->file('favicon'),
                (string) $request->input('fit', 'contain'),
                (float) $request->input('zoom', 1),
                (float) $request->input('shift_x', 0) / 100,
                (float) $request->input('shift_y', 0) / 100,
                (string) $request->input('bg', 'transparent'),
            );
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['favicon' => $e->getMessage()]);
        }

        return redirect()->route('billing-settings.index')
            ->with('status', 'Ikon situs disimpan. Jika tab browser belum berubah, muat ulang dengan refresh keras.');
    }

    public function updatePayments(Request $request): RedirectResponse
    {
        $settings = BillingSetting::current();

        if ($request->has('reset')) {
            $this->guardNoPendingPayments();

            $settings->forceFill([
                'payment_gateway' => null,
                'midtrans_mode' => null,
                'midtrans_server_key' => null,
                'midtrans_signature_key' => null,
            ])->save();

            return redirect()->route('billing-settings.index')
                ->with('status', 'Integrasi pembayaran dikembalikan ke nilai .env.');
        }

        $data = $request->validate([
            'payment_gateway' => ['required', Rule::in(array_keys(PaymentSettings::GATEWAYS))],
            'midtrans_mode' => ['required', Rule::in(array_keys(PaymentSettings::MODES))],
            'midtrans_server_key' => ['nullable', 'string', 'max:200', 'regex:/^\S+$/'],
            'midtrans_signature_key' => ['nullable', 'string', 'max:200', 'regex:/^\S+$/'],
        ], [
            'payment_gateway.in' => 'Gateway tidak valid.',
            'midtrans_mode.in' => 'Mode tidak valid.',
            'midtrans_server_key.regex' => 'Server Key tidak boleh memuat spasi.',
            'midtrans_signature_key.regex' => 'Signature Key tidak boleh memuat spasi.',
        ]);

        $newServer = trim((string) ($data['midtrans_server_key'] ?? ''));
        $newSignature = trim((string) ($data['midtrans_signature_key'] ?? ''));
        $mode = (string) $data['midtrans_mode'];
        $effectiveServer = $newServer !== '' ? $newServer : PaymentSettings::midtransServerKey();

        if ($data['payment_gateway'] === 'midtrans' && $effectiveServer === '') {
            throw ValidationException::withMessages([
                'midtrans_server_key' => 'Isi Server Key Midtrans sebelum memilih Midtrans.',
            ]);
        }

        if ($effectiveServer !== '') {
            $sandboxKey = str_starts_with($effectiveServer, 'SB-');

            if ($mode === 'sandbox' && ! $sandboxKey) {
                throw ValidationException::withMessages([
                    'midtrans_server_key' => 'Mode Sandbox memakai Server Key berawalan SB-. Kunci ini bukan kunci sandbox.',
                ]);
            }

            if ($mode === 'production' && $sandboxKey) {
                throw ValidationException::withMessages([
                    'midtrans_server_key' => 'Mode Produksi tidak boleh memakai Server Key sandbox (SB-).',
                ]);
            }
        }

        $changed = $data['payment_gateway'] !== PaymentSettings::gateway()
            || $mode !== PaymentSettings::midtransMode()
            || ($newServer !== '' && $newServer !== PaymentSettings::midtransServerKey())
            || ($newSignature !== '' && $newSignature !== PaymentSettings::midtransSignatureKey());

        if ($changed) {
            $this->guardNoPendingPayments();
        }

        $attributes = [
            'payment_gateway' => $data['payment_gateway'],
            'midtrans_mode' => $mode,
        ];

        if ($newServer !== '') {
            $attributes['midtrans_server_key'] = $newServer;
        }

        if ($newSignature !== '') {
            $attributes['midtrans_signature_key'] = $newSignature;
        }

        $settings->forceFill($attributes)->save();

        return redirect()->route('billing-settings.index')
            ->with('status', 'Integrasi pembayaran disimpan. Gunakan tombol Tes koneksi untuk memastikan kunci diterima.');
    }

    public function testPayments(): RedirectResponse
    {
        $result = app(MidtransClient::class)->checkCredentials();

        if (! $result['ok']) {
            return redirect()->route('billing-settings.index')
                ->withErrors(['midtrans_server_key' => $result['message']]);
        }

        return redirect()->route('billing-settings.index')->with('status', $result['message']);
    }

    private function guardNoPendingPayments(): void
    {
        if (TripayPayment::where('status', TripayPayment::PENDING)->exists()) {
            throw ValidationException::withMessages([
                'payment_gateway' => 'Masih ada pembayaran pelanggan yang menunggu. Tunggu selesai atau kedaluwarsa sebelum mengubah gateway, mode, atau kunci.',
            ]);
        }
    }

    public function updatePaymentFees(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $request->validate([
            'fees' => ['required', 'array'],
            'fees.*.percent' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'fees.*.flat' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], [
            'fees.*.percent.max' => 'Persen biaya maksimal 20.',
            'fees.*.flat.max' => 'Biaya tetap maksimal Rp100.000.',
        ]);

        $fees = [];
        foreach (array_keys(\App\Services\PaymentSettings::FEE_GROUPS) as $key) {
            $p = trim((string) $request->input("fees.$key.percent"));
            $f = trim((string) $request->input("fees.$key.flat"));

            if ($p === '' && $f === '') {
                continue;
            }

            $fees[$key] = [
                'percent' => (float) str_replace(',', '.', $p ?: '0'),
                'flat' => (int) ($f ?: 0),
            ];
        }

        \App\Models\BillingSetting::current()->forceFill(['midtrans_fees' => $fees ?: null])->save();

        return back()->with('status', 'Biaya admin pembayaran diperbarui.');
    }
}
