<?php

namespace App\Http\Controllers;

use App\Models\BillingSetting;
use App\Services\LoginLogo;
use App\Services\LoginScreen;
use App\Services\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginScreenExtraController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $settings = BillingSetting::current();

        if ($request->has('reset')) {
            $settings->forceFill(['login_screen' => null])->save();

            return redirect()->route('billing-settings.index')
                ->with('status', 'Tampilan login dikembalikan ke bawaan.');
        }

        $line = 'regex:/^[^[:cntrl:]]*$/u';

        $data = $request->validate([
            'login_headline' => ['required', 'string', $line, 'max:100'],
            'login_tagline' => ['required', 'string', $line, 'max:80'],
            'login_points' => ['required', 'string', 'max:400'],
            'login_form_title' => ['required', 'string', $line, 'max:40'],
            'login_message' => ['required', 'string', $line, 'max:100'],
            'login_accent' => ['required', Rule::in(array_keys(LoginScreen::ACCENTS))],
            'theme' => ['required', Rule::in(array_keys(LoginScreen::THEMES))],
            'login_label' => ['required', 'string', $line, 'max:60'],
            'login_placeholder' => ['required', 'string', $line, 'max:80'],
            'footer' => ['nullable', 'string', $line, 'max:120'],
            'help_text' => ['nullable', 'string', $line, 'max:60'],
            'help_whatsapp' => ['nullable', 'regex:/^[0-9+\s\-]{8,20}$/'],
            'show_art' => ['required', 'boolean'],
            'accent_hex' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
            'logo_fit' => ['nullable', Rule::in(['contain', 'cover'])],
            'logo_zoom' => ['nullable', 'numeric', 'between:0.5,3'],
            'logo_shift_x' => ['nullable', 'numeric', 'between:-50,50'],
            'logo_shift_y' => ['nullable', 'numeric', 'between:-50,50'],
            'logo_bg' => ['nullable', Rule::in(['transparent', 'white'])],
        ], [
            'login_headline.regex' => 'Judul utama harus satu baris.',
            'login_tagline.regex' => 'Tagline harus satu baris.',
            'login_form_title.regex' => 'Judul form harus satu baris.',
            'login_message.regex' => 'Pesan sebelum login harus satu baris.',
            'login_accent.in' => 'Warna aksen tidak valid.',
            'theme.in' => 'Tema tidak valid.',
            'login_label.regex' => 'Label isian harus satu baris.',
            'login_placeholder.regex' => 'Placeholder harus satu baris.',
            'footer.regex' => 'Footer harus satu baris.',
            'help_text.regex' => 'Teks bantuan harus satu baris.',
            'help_whatsapp.regex' => 'Nomor WhatsApp hanya boleh berisi angka, spasi, tanda + atau -.',
            'accent_hex.regex' => 'Warna harus berformat #RRGGBB.',
            'logo.mimes' => 'Gunakan gambar PNG, JPG, atau WebP. SVG tidak diizinkan.',
            'logo.max' => 'Ukuran logo maksimal 1 MB.',
            'logo.uploaded' => 'Unggahan gagal. Pastikan ukuran logo maksimal 1 MB.',
            'logo_fit.in' => 'Mode logo tidak valid.',
            'logo_zoom.between' => 'Zoom logo harus antara 0,5 dan 3.',
            'logo_shift_x.between' => 'Geser horizontal logo harus antara -50 dan 50.',
            'logo_shift_y.between' => 'Geser vertikal logo harus antara -50 dan 50.',
            'logo_bg.in' => 'Latar logo tidak valid.',
        ]);

        $points = array_values(array_filter(
            array_map('trim', preg_split('/\r\n|\r|\n/', (string) $data['login_points']) ?: []),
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

        foreach (['login_headline', 'login_tagline', 'login_points', 'login_form_title', 'login_message', 'login_label', 'login_placeholder', 'footer', 'help_text'] as $field) {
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

        $logo = $request->file('logo');

        if ($logo instanceof UploadedFile) {
            try {
                LoginLogo::store(
                    $logo,
                    (string) $request->input('logo_fit', 'contain'),
                    (float) $request->input('logo_zoom', 1),
                    (float) $request->input('logo_shift_x', 0) / 100,
                    (float) $request->input('logo_shift_y', 0) / 100,
                    (string) $request->input('logo_bg', 'transparent'),
                );
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['logo' => $e->getMessage()]);
            }
        } elseif ($request->boolean('remove_logo')) {
            LoginLogo::reset();
        }

        $current = LoginScreen::raw($settings->getAttribute('login_screen'));

        $settings->forceFill(['login_screen' => array_merge($current, [
            'headline' => trim((string) $data['login_headline']),
            'tagline' => trim((string) $data['login_tagline']),
            'points' => $points,
            'form_title' => trim((string) $data['login_form_title']),
            'message' => trim((string) $data['login_message']),
            'accent' => $data['login_accent'],
            'theme' => $data['theme'],
            'login_label' => trim((string) $data['login_label']),
            'login_placeholder' => trim((string) $data['login_placeholder']),
            'footer' => trim((string) ($data['footer'] ?? '')),
            'help_text' => trim((string) ($data['help_text'] ?? '')),
            'help_whatsapp' => $phone,
            'show_art' => (bool) $data['show_art'],
            'accent_hex' => $hex,
        ])])->save();

        return redirect()->route('billing-settings.index')
            ->with('status', 'Tampilan login disimpan.');
    }
}
