<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LoginScreen
{
    public const PLACEHOLDERS = ['{nama}', '{slug}'];

    public const THEMES = ['dark' => 'Gelap', 'light' => 'Terang', 'auto' => 'Ikut perangkat'];

    public const EXTRA_KEYS = [
        'theme', 'footer', 'login_label', 'login_placeholder',
        'help_whatsapp', 'help_text', 'show_art', 'accent_hex',
    ];

    /**
     * Daftar nilai tiap mode: aksen, primer, primer hover, garis primer,
     * lalu tiga warna latar panel kiri.
     */
    public const ACCENTS = [
        'teal' => [
            'label' => 'Teal (bawaan)', 'swatch' => '#14b8a6',
            'dark' => ['#5eead4', '#0f766e', '#115e59', '#0d9488', '#143b51', '#0b1a2c', '#091321'],
            'light' => ['#087f86', '#0f766e', '#115e59', '#0f766e', '#d7eff3', '#e8f3f7', '#f1f6fb'],
        ],
        'blue' => [
            'label' => 'Biru', 'swatch' => '#3b82f6',
            'dark' => ['#93c5fd', '#1d4ed8', '#1e40af', '#3b82f6', '#14305a', '#0b1a2c', '#091321'],
            'light' => ['#1d4ed8', '#1d4ed8', '#1e40af', '#1d4ed8', '#d9e6fb', '#e8eff9', '#f1f6fb'],
        ],
        'violet' => [
            'label' => 'Ungu', 'swatch' => '#8b5cf6',
            'dark' => ['#c4b5fd', '#6d28d9', '#5b21b6', '#8b5cf6', '#2a1f5a', '#0f1630', '#091321'],
            'light' => ['#6d28d9', '#6d28d9', '#5b21b6', '#6d28d9', '#e6e0f9', '#eeeaf9', '#f3f1fb'],
        ],
        'rose' => [
            'label' => 'Merah muda', 'swatch' => '#e11d48',
            'dark' => ['#fda4af', '#be123c', '#9f1239', '#e11d48', '#4a1830', '#1a1226', '#091321'],
            'light' => ['#be123c', '#be123c', '#9f1239', '#be123c', '#f9dfe6', '#f9eaee', '#fbf1f4'],
        ],
        'amber' => [
            'label' => 'Oranye', 'swatch' => '#d97706',
            'dark' => ['#fcd34d', '#b45309', '#92400e', '#d97706', '#4a3412', '#1a1710', '#091321'],
            'light' => ['#b45309', '#b45309', '#92400e', '#b45309', '#f9ecd2', '#faf1e0', '#fbf6ec'],
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'headline' => 'Kelola tagihan dan *jaringan* dalam satu tempat.',
            'tagline' => 'Billing PPPoE & Tagihan Pelanggan',
            'points' => [
                'Invoice dan pembayaran pelanggan',
                'Isolir dan buka isolir pelanggan',
                'Status online per router',
            ],
            'form_title' => 'Masuk ke akun',
            'message' => 'Silakan login untuk melanjutkan.',
            'accent' => 'teal',
            'theme' => 'dark',
            'footer' => '',
            'login_label' => 'Username, email, atau kode pelanggan',
            'login_placeholder' => 'Username, email, atau kode pelanggan (PLG-...)',
            'help_whatsapp' => '',
            'help_text' => 'Butuh bantuan? Hubungi admin',
            'show_art' => true,
            'accent_hex' => '',
        ];
    }

    public static function normalizeHex(mixed $value): string
    {
        $value = is_string($value) ? strtolower(trim($value)) : '';

        return preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : '';
    }

    public static function contrastWithWhite(string $hex): float
    {
        $weights = [0.2126, 0.7152, 0.0722];
        $lum = 0.0;

        foreach ([1, 3, 5] as $n => $i) {
            $c = hexdec(substr($hex, $i, 2)) / 255;
            $c = $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            $lum += $weights[$n] * $c;
        }

        return 1.05 / ($lum + 0.05);
    }

    private static function mix(string $a, string $b, float $weight): string
    {
        $out = '#';

        foreach ([1, 3, 5] as $i) {
            $x = hexdec(substr($a, $i, 2));
            $y = hexdec(substr($b, $i, 2));
            $out .= str_pad(dechex((int) round($x * $weight + $y * (1 - $weight))), 2, '0', STR_PAD_LEFT);
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private static function custom(string $h): array
    {
        return [
            'dark' => [self::mix($h, '#ffffff', 0.45), $h, self::mix($h, '#000000', 0.78), $h, self::mix($h, '#0b1a2c', 0.3), '#0b1a2c', '#091321'],
            'light' => [$h, $h, self::mix($h, '#000000', 0.8), $h, self::mix($h, '#ffffff', 0.18), self::mix($h, '#ffffff', 0.1), '#f1f6fb'],
        ];
    }

    /**
     * Nilai tersimpan digabung dengan bawaan. Kunci lama diabaikan.
     *
     * @return array<string, mixed>
     */
    public static function raw(mixed $stored): array
    {
        $defaults = self::defaults();

        if (! is_array($stored)) {
            return $defaults;
        }

        $merged = array_replace($defaults, array_intersect_key($stored, $defaults));

        if (! is_string($merged['accent']) || ! isset(self::ACCENTS[$merged['accent']])) {
            $merged['accent'] = 'teal';
        }

        $points = is_array($merged['points'])
            ? array_values(array_filter(array_map(fn ($p) => trim((string) $p), $merged['points']), fn ($p) => $p !== ''))
            : [];
        $merged['points'] = $points === [] ? $defaults['points'] : array_slice($points, 0, 4);

        $merged['theme'] = is_string($merged['theme']) && isset(self::THEMES[$merged['theme']]) ? $merged['theme'] : 'dark';

        foreach (['footer', 'login_label', 'login_placeholder', 'help_whatsapp', 'help_text'] as $key) {
            $merged[$key] = is_string($merged[$key]) ? trim($merged[$key]) : $defaults[$key];
        }

        foreach (['login_label', 'login_placeholder'] as $key) {
            if ($merged[$key] === '') {
                $merged[$key] = $defaults[$key];
            }
        }

        $merged['show_art'] = filter_var($merged['show_art'], FILTER_VALIDATE_BOOLEAN);
        $merged['accent_hex'] = self::normalizeHex($merged['accent_hex']);

        return $merged;
    }

    public static function headlineHtml(string $text): string
    {
        $safe = e($text);

        return preg_replace('/\*(.+?)\*/u', '<b>$1</b>', $safe) ?? $safe;
    }

    public static function render(string $text, string $name, string $slug): string
    {
        return str_replace(self::PLACEHOLDERS, [$name, $slug], $text);
    }

    /**
     * CSS penimpa variabel tema untuk halaman login.
     */
    public static function css(string $key, string $hex = ''): string
    {
        $hex = self::normalizeHex($hex);
        $palette = $hex !== '' ? self::custom($hex) : (self::ACCENTS[$key] ?? self::ACCENTS['teal']);
        $out = '';

        foreach (['dark', 'light'] as $mode) {
            [$accent, $primary, $hover, $line, $a1, $a2, $a3] = $palette[$mode];
            $out .= 'html[data-theme="'.$mode.'"]{'
                .'--ui-accent:'.$accent.';'
                .'--ui-primary:'.$primary.';'
                .'--ui-primary-hover:'.$hover.';'
                .'--ui-primary-line:'.$line.';'
                .'--ui-login-art:radial-gradient(ellipse at 45% 42%,'.$a1.' 0%,'.$a2.' 48%,'.$a3.' 90%)}';
        }

        return $out;
    }

    /**
     * Data siap pakai untuk halaman login (penanda sudah diganti).
     *
     * @return array<string, mixed>
     */
    public static function forLogin(): array
    {
        $name = '';
        $stored = null;

        try {
            $row = DB::table('billing_settings')->where('id', 1)->first();
            $name = trim((string) ($row->business_name ?? ''));
            $json = $row->login_screen ?? null;
            $stored = is_string($json) ? json_decode($json, true) : null;
        } catch (\Throwable $e) {
            $stored = null;
        }

        $name = $name !== '' ? $name : 'MacBilling';
        $slug = Str::slug($name) ?: 'macbilling';
        $raw = self::raw($stored);
        $r = fn ($text) => self::render((string) $text, $name, $slug);

        $phone = $raw['help_whatsapp'] !== '' ? WhatsAppMessage::phone($raw['help_whatsapp']) : null;

        return [
            'name' => $name,
            'slug' => $slug,
            'headline_html' => self::headlineHtml($r($raw['headline'])),
            'tagline' => $r($raw['tagline']),
            'points' => array_values(array_map($r, (array) $raw['points'])),
            'form_title' => $r($raw['form_title']),
            'message' => $r($raw['message']),
            'accent' => (string) $raw['accent'],
            'accent_hex' => (string) $raw['accent_hex'],
            'theme' => (string) $raw['theme'],
            'footer' => $r($raw['footer']),
            'login_label' => $r($raw['login_label']),
            'login_placeholder' => $r($raw['login_placeholder']),
            'help_text' => $r($raw['help_text']),
            'help_url' => $phone === null ? null : 'https://wa.me/'.$phone,
            'show_art' => (bool) $raw['show_art'],
            'logo_url' => LoginLogo::url(),
        ];
    }
}
