<?php

namespace App\Http\Controllers;

use App\Models\BillingSetting;
use App\Services\LoginLogo;
use App\Services\LoginScreen;
use App\Services\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginScreenExtraController extends Controller
{
    public function edit()
    {
        $settings = BillingSetting::current();

        return response()->view('billing-settings.login-extra', [
            'form' => LoginScreen::raw($settings->getAttribute('login_screen')),
            'logoUrl' => LoginLogo::url(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): RedirectResponse
    {
        $line = 'regex:/^[^[:cntrl:]]*$/u';

        $data = $request->validate([
            'theme' => ['required', Rule::in(array_keys(LoginScreen::THEMES))],
            'login_label' => ['required', 'string', $line, 'max:60'],
            'login_placeholder' => ['required', 'string', $line, 'max:80'],
            'footer' => ['nullable', 'string', $line, 'max:120'],
            'help_text' => ['nullable', 'string', $line, 'max:60'],
            'help_whatsapp' => ['nullable', 'regex:/^[0-9+\s\-]{8,20}$/'],
            'show_art' => ['required', 'boolean'],
            'accent_hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ], [
            'theme.in' => 'Tema tidak valid.',
            'login_label.regex' => 'Label isian harus satu baris.',
            'login_placeholder.regex' => 'Placeholder harus satu baris.',
            'footer.regex' => 'Footer harus satu baris.',
            'help_text.regex' => 'Teks bantuan harus satu baris.',
            'help_whatsapp.regex' => 'Nomor WhatsApp hanya boleh berisi angka, spasi, tanda + atau -.',
            'accent_hex.regex' => 'Warna harus berformat #RRGGBB.',
        ]);

        $allowed = array_map(fn ($marker) => trim($marker, '{}'), LoginScreen::PLACEHOLDERS);

        foreach (['login_label', 'login_placeholder', 'footer', 'help_text'] as $field) {
            preg_match_all('/\{([a-z_]+)\}/', (string) ($data[$field] ?? ''), $found);
            $unknown = array_values(array_diff($found[1], $allowed));

            if ($unknown) {
                throw ValidationException::withMessages([
                    $field => 'Penanda tidak dikenal: {'.implode('}, {', $unknown).'}',
                ]);
            }
        }

        $phone = trim((string) ($data['help_whatsapp'] ?? ''));

        if ($phone !== '' && WhatsAppMessage::phone($phone) === null) {
            throw ValidationException::withMessages(['help_whatsapp' => 'Nomor WhatsApp tidak valid.']);
        }

        $hex = LoginScreen::normalizeHex($data['accent_hex'] ?? '');

        if ($hex !== '') {
            $ratio = LoginScreen::contrastWithWhite($hex);

            if ($ratio < 4.5) {
                throw ValidationException::withMessages([
                    'accent_hex' => 'Warna terlalu terang untuk tombol berteks putih (kontras '
                        .number_format($ratio, 1, ',', '.').':1, minimal 4,5:1). Pilih warna lebih gelap.',
                ]);
            }
        }

        $settings = BillingSetting::current();
        $current = LoginScreen::raw($settings->getAttribute('login_screen'));

        $settings->forceFill(['login_screen' => array_merge($current, [
            'theme' => $data['theme'],
            'login_label' => trim($data['login_label']),
            'login_placeholder' => trim($data['login_placeholder']),
            'footer' => trim((string) ($data['footer'] ?? '')),
            'help_text' => trim((string) ($data['help_text'] ?? '')),
            'help_whatsapp' => $phone,
            'show_art' => (bool) $data['show_art'],
            'accent_hex' => $hex,
        ])])->save();

        return redirect()->route('billing-settings.login-extra')
            ->with('status', 'Tampilan login lanjutan disimpan.');
    }

    public function logo(Request $request): RedirectResponse
    {
        if ($request->has('reset')) {
            LoginLogo::reset();

            return redirect()->route('billing-settings.login-extra')
                ->with('status', 'Logo dikembalikan ke ikon bawaan.');
        }

        $request->validate([
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
        ], [
            'logo.required' => 'Pilih gambar terlebih dahulu.',
            'logo.file' => 'Berkas gambar tidak valid.',
            'logo.mimes' => 'Gunakan gambar PNG, JPG, atau WebP. SVG tidak diizinkan.',
            'logo.max' => 'Ukuran gambar maksimal 1 MB.',
            'logo.uploaded' => 'Unggahan gagal. Pastikan ukuran gambar maksimal 1 MB.',
        ]);

        try {
            LoginLogo::store($request->file('logo'));
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['logo' => $e->getMessage()]);
        }

        return redirect()->route('billing-settings.login-extra')
            ->with('status', 'Logo disimpan.');
    }
}
