<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.favicon')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1425">
    <link rel="manifest" href="/manifest.webmanifest">
    @auth<script src="/js/idle-lock.js?v=2" defer></script>@endauth
    <title>Pengaturan | Tagihan dan Management Jaringan</title>

    @foreach([
        'billing-settings',
        'billing-theme',
        'billing-page-header',
        'billing-launcher',
        'billing-network-header',
    ] as $stylesheet)
        <link rel="stylesheet"
            href="{{ asset('css/'.$stylesheet.'.css') }}?v={{ filemtime(public_path('css/'.$stylesheet.'.css')) }}">
    @endforeach

    <script src="{{ asset('js/billing-theme.js') }}?v={{ filemtime(public_path('js/billing-theme.js')) }}"></script>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'Pengaturan'])

    <main class="settings-page">
        <div class="settings-heading">
            <span class="settings-eyebrow">PREFERENSI BILLING</span>
            <h1>Pengaturan</h1>
            <p>Pilih menu di bawah untuk membuka pengaturannya.</p>
        </div>

        @if(session('status'))
            <div class="settings-notice" role="status">{{ session('status') }}</div>
        @endif

        @if($errors->any())
            <div class="settings-error" role="alert">
                <ul>
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('billing-settings.update') }}">
            @csrf
            @method('PUT')

            <details class="settings-section settings-menu" {{ $errors->hasAny(['default_invoice_day', 'due_grace_days']) ? 'open' : '' }} aria-labelledby="billing-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">01</span>
                    <div>
                        <h2 id="billing-heading">Penagihan</h2>
                        <p>Nilai bawaan untuk pelanggan yang mengikuti pengaturan bersama.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field" style="margin-top:18px">
                    <label for="default-invoice-day">Tanggal tagihan bawaan</label>
                    <select id="default-invoice-day" name="default_invoice_day" required>
                        <option value="">Pilih tanggal</option>
                        @for($day = 1; $day <= 31; $day++)
                            <option value="{{ $day }}"
                                @selected((string) old('default_invoice_day', $settings->default_invoice_day) === (string) $day)>
                                Tanggal {{ $day }}
                            </option>
                        @endfor
                    </select>
                    <p class="settings-help">Tanggal penerbitan invoice setiap bulan. Invoice menagih pemakaian periode sebelumnya.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="due-grace-days">Tenggang jatuh tempo (hari)</label>
                    <input id="due-grace-days" name="due_grace_days" type="number"
                        min="0" max="60" step="1" required
                        value="{{ old('due_grace_days', $settings->due_grace_days ?? 0) }}">
                    <p class="settings-help">0 berarti jatuh tempo sama dengan tanggal terbit. Berlaku untuk invoice yang diterbitkan setelah ini.</p>
                </div>

            </div>
            </details>

            <details class="settings-section settings-menu" aria-labelledby="isolation-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">02</span>
                    <div>
                        <h2 id="isolation-heading">Isolir layanan</h2>
                        <p>Pengaturan ini tidak langsung menjalankan tindakan pada router.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-mode">
                    <div>
                        <h3>Manual</h3>
                        <p>
                            Isolir dan pemulihan layanan nantinya dilakukan
                            melalui tindakan pelanggan dengan konfirmasi.
                        </p>
                    </div>
                    <span class="settings-mode-badge">Dipilih</span>
                </div>

                <input type="hidden" name="isolation_mode" value="manual">

                <div class="settings-mode settings-mode-unavailable">
                    <div>
                        <h3>Otomatis</h3>
                        <p>
                            Belum tersedia. Akan dibahas kembali setelah modul
                            tagihan dan tindakan isolir manual selesai diuji.
                        </p>
                    </div>
                    <button type="button" class="settings-switch" disabled
                        aria-label="Isolir otomatis belum tersedia">
                        <span aria-hidden="true"></span>
                    </button>
                </div>

                <p class="settings-help">
                    Masa tenggang belum diaktifkan karena mode otomatis belum tersedia.
                    Menyimpan pengaturan tidak mengisolir atau memulihkan pelanggan.
                </p>
            </div>
            </details>

            <details class="settings-section settings-menu" {{ $errors->hasAny(['tax_name', 'tax_rate', 'tax_mode', 'default_tax_enabled']) ? 'open' : '' }} aria-labelledby="tax-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">03</span>
                    <div>
                        <h2 id="tax-heading">Pajak</h2>
                        <p>Digunakan untuk pelanggan yang mengikuti pengaturan pajak.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field">
                    <label for="tax-name">Nama pajak</label>
                    <input id="tax-name" name="tax_name" required maxlength="50"
                        value="{{ old('tax_name', $settings->tax_name) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="tax-rate">Tarif pajak (%)</label>
                    <input id="tax-rate" name="tax_rate" type="number"
                        min="0" max="100" step="0.01" required
                        value="{{ old('tax_rate', number_format($settings->tax_rate_bps / 100, 2, '.', '')) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="tax-mode">Metode perhitungan</label>
                    <select id="tax-mode" name="tax_mode" required>
                        <option value="include" @selected(old('tax_mode', $settings->tax_mode) === 'include')>Include · Termasuk harga</option>
                        <option value="exclude" @selected(old('tax_mode', $settings->tax_mode) === 'exclude')>Exclude · Ditambahkan ke harga</option>
                    </select>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="default-tax">Default pajak pelanggan baru</label>
                    <select id="default-tax" name="default_tax_enabled" required>
                        <option value="0" @selected((string) old('default_tax_enabled', (int) $settings->default_tax_enabled) === '0')>Tidak dikenakan</option>
                        <option value="1" @selected((string) old('default_tax_enabled', (int) $settings->default_tax_enabled) === '1')>Ikuti pengaturan pajak</option>
                    </select>
                </div>
                <p class="settings-help">Perubahan default tidak mengubah pilihan pajak pelanggan lama.</p>
            </div>
            </details>

            <details class="settings-section settings-menu" {{ $errors->hasAny(['wa_template']) ? 'open' : '' }} aria-labelledby="wa-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">04</span>
                    <div>
                        <h2 id="wa-heading">Pesan WhatsApp</h2>
                        <p>Template pesan informasi tagihan untuk tombol WhatsApp.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field">
                    <label for="wa-template">Template pesan</label>
                    <textarea id="wa-template" name="wa_template" rows="11" maxlength="1500">{{ old('wa_template', $settings->wa_template ?: \App\Services\WhatsAppMessage::DEFAULT_TEMPLATE) }}</textarea>
                    <p class="settings-help">
                        Penanda yang tersedia:
                        @foreach(\App\Services\WhatsAppMessage::PLACEHOLDERS as $marker)
                            <code>{{ $marker }}</code>
                        @endforeach
                        . Kosongkan kolom ini lalu simpan untuk memakai template bawaan.
                        Jangan menuliskan password atau data rahasia di template.
                    </p>
                </div>
            </div>
            </details>

            <details class="settings-section settings-menu" aria-labelledby="generate-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">05</span>
                    <div>
                        <h2 id="generate-heading">Penerbitan tagihan</h2>
                        <p>Terbitkan invoice manual per bulan untuk pelanggan yang dipilih. Penerbitan otomatis belum dijadwalkan.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field" style="margin-top:18px">
                    <a class="settings-save settings-button-link" href="{{ route('invoices.create') }}">Generate tagihan</a>
                    <p class="settings-help">Halaman ini hanya membuka daftar pelanggan yang bisa ditagih. Invoice baru terbit setelah Anda memilih dan mengonfirmasi.</p>
                </div>
            </div>
            </details>

            <details class="settings-section settings-menu" {{ $errors->hasAny(['receipt_template']) ? 'open' : '' }} aria-labelledby="receipt-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">06</span>
                    <div>
                        <h2 id="receipt-heading">Template nota</h2>
                        <p>Isi nota pembayaran untuk tampilan, WhatsApp, dan cetak.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field">
                    <label for="receipt-template">Template nota</label>
                    <textarea id="receipt-template" name="receipt_template" rows="16" maxlength="2000">{{ old('receipt_template', $settings->receipt_template ?: \App\Services\ReceiptText::DEFAULT_TEMPLATE) }}</textarea>
                    <p class="settings-help">
                        Penanda yang tersedia:
                        @foreach(\App\Services\ReceiptText::PLACEHOLDERS as $marker)
                            <code>{{ $marker }}</code>
                        @endforeach
                        . Tambahkan nama usaha, alamat, atau rekening langsung di teks template.
                        Baris yang berisi {sisa_tagihan}, {titip_saldo}, atau {saldo_titip} otomatis hilang jika nilainya nol. Kosongkan lalu simpan untuk memakai template bawaan.
                    </p>
                </div>
            </div>
            </details>

            <div class="settings-save-row">
                <p>
                    @if($settings->default_due_day === null)
                        Jatuh tempo bawaan belum diatur.
                    @else
                        Tersimpan: tanggal {{ $settings->default_due_day }} setiap bulan.
                    @endif
                </p>
                <button class="settings-save" type="submit">Simpan pengaturan</button>
            </div>

            <p class="settings-footnote">
                Tahap ini menyimpan kebijakan sebagai fondasi modul Pelanggan dan Tagihan.
                Penerbitan tagihan serta eksekusi isolir belum dijalankan.
            </p>
        </form>

        <form method="POST" action="{{ route('business-profile.update') }}">
            @csrf
            @method('PUT')

            <details class="settings-section settings-menu" {{ $errors->has('business_name') ? 'open' : '' }} aria-labelledby="profile-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">07</span>
                    <div>
                        <h2 id="profile-heading">Profil usaha</h2>
                        <p>Nama usaha sebagai identitas bisnis di aplikasi.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field" style="margin-top:18px">
                    <label for="business-name">Nama usaha</label>
                    <input id="business-name" type="text" name="business_name"
                        value="{{ old('business_name', $settings->business_name) }}"
                        maxlength="100" required>
                    <p class="settings-help">Maksimal 100 karakter. Gunakan nama usaha yang ingin ditampilkan.</p>
                </div>

                <div class="settings-save-row">
                    <p>Nama ini dipakai di dashboard dan halaman login.</p>
                    <button class="settings-save" type="submit">Simpan profil usaha</button>
                </div>
            </div>
            </details>
        </form>

        <form method="POST" action="{{ route('billing-settings.favicon') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            @php
                $hasCustomFavicon = \App\Services\FaviconMaker::exists();
                $faviconPreview = $hasCustomFavicon
                    ? '/brand/favicon-32.png?v='.filemtime(public_path('brand/favicon-32.png'))
                    : '/favicon.ico';
            @endphp

            <details class="settings-section settings-menu" {{ $errors->has('favicon') ? 'open' : '' }} aria-labelledby="favicon-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">08</span>
                    <div>
                        <h2 id="favicon-heading">Ikon situs (favicon)</h2>
                        <p>Gambar kecil di tab browser dan layar utama ponsel.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <div class="settings-field" style="margin-top:18px">
                    <label>Sedang dipakai</label>
                    <p style="display:flex;align-items:center;gap:10px;margin:0">
                        <img src="{{ $faviconPreview }}" width="32" height="32" alt="" style="border-radius:6px">
                        <span class="settings-help" style="margin:0">{{ $hasCustomFavicon ? 'Ikon kustom' : 'Ikon bawaan' }}</span>
                    </p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="favicon-file">Unggah gambar baru</label>
                    <input id="favicon-file" name="favicon" type="file" accept="image/png,image/jpeg,image/webp" required>
                    <p class="settings-help">
                        PNG, JPG, atau WebP, minimal 64 x 64 piksel, maksimal 1 MB. Atur mode, zoom, dan posisi di bawah; pratinjau menunjukkan hasilnya. Browser menyimpan ikon cukup lama, jadi perubahan
                        kadang baru terlihat setelah refresh keras atau membuka ulang tab.
                    </p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label>Pratinjau dan penyesuaian</label>
                    <canvas id="fav-canvas" width="128" height="128"
                        style="width:128px;height:128px;border:1px solid #8884;border-radius:8px;background:repeating-conic-gradient(#8883 0% 25%, transparent 0% 50%) 50% / 16px 16px"></canvas>
                    <div style="display:grid;gap:10px;margin-top:12px;max-width:360px">
                        <label>Mode
                            <select name="fit" id="fav-fit">
                                <option value="contain">Pas semua (tidak terpotong)</option>
                                <option value="cover">Potong tengah</option>
                            </select>
                        </label>
                        <label>Zoom <output id="fav-zoom-out">1,00×</output>
                            <input type="range" name="zoom" id="fav-zoom" min="0.5" max="3" step="0.05" value="1">
                        </label>
                        <label>Geser horizontal <output id="fav-x-out">0%</output>
                            <input type="range" name="shift_x" id="fav-x" min="-50" max="50" step="1" value="0">
                        </label>
                        <label>Geser vertikal <output id="fav-y-out">0%</output>
                            <input type="range" name="shift_y" id="fav-y" min="-50" max="50" step="1" value="0">
                        </label>
                        <label>Latar
                            <select name="bg" id="fav-bg">
                                <option value="transparent">Transparan</option>
                                <option value="white">Putih</option>
                            </select>
                        </label>
                    </div>
                </div>
                <script>
                (function () {
                    var file = document.getElementById('favicon-file');
                    if (!file) return;
                    var form = file.form, c = document.getElementById('fav-canvas'), ctx = c.getContext('2d'), S = c.width, img = null;
                    function v(n) { return form.elements[n].value; }
                    function draw() {
                        ctx.clearRect(0, 0, S, S);
                        if (v('bg') === 'white') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, S, S); }
                        if (!img) return;
                        var w = img.naturalWidth, h = img.naturalHeight, z = parseFloat(v('zoom')) || 1;
                        var base = v('fit') === 'cover' ? Math.max(S / w, S / h) : Math.min(S / w, S / h);
                        var dw = w * base * z, dh = h * base * z;
                        var dx = (S - dw) / 2 + (parseFloat(v('shift_x')) || 0) / 100 * S;
                        var dy = (S - dh) / 2 + (parseFloat(v('shift_y')) || 0) / 100 * S;
                        ctx.drawImage(img, dx, dy, dw, dh);
                    }
                    function labels() {
                        document.getElementById('fav-zoom-out').textContent = (parseFloat(v('zoom')) || 1).toFixed(2).replace('.', ',') + '×';
                        document.getElementById('fav-x-out').textContent = v('shift_x') + '%';
                        document.getElementById('fav-y-out').textContent = v('shift_y') + '%';
                    }
                    file.addEventListener('change', function () {
                        var f = file.files && file.files[0];
                        if (!f) { img = null; draw(); return; }
                        var u = URL.createObjectURL(f), i = new Image();
                        i.onload = function () { img = i; draw(); URL.revokeObjectURL(u); };
                        i.src = u;
                    });
                    form.addEventListener('input', function () { labels(); draw(); });
                    form.addEventListener('change', function () { labels(); draw(); });
                    labels(); draw();
                })();
                </script>

                <div class="settings-save-row">
                    <p>Ikon yang sama dipakai di semua halaman.</p>
                    <div>
                        @if($hasCustomFavicon)
                            <button class="settings-save settings-save-secondary" type="submit" name="reset" value="1" formnovalidate
                                onclick="return confirm('Kembalikan ikon situs ke bawaan?')">Kembalikan bawaan</button>
                        @endif
                        <button class="settings-save" type="submit">Simpan ikon</button>
                    </div>
                </div>
            </div>
            </details>
        </form>

        @php($loginForm = \App\Services\LoginScreen::raw($settings->getAttribute('login_screen')))
        @php($loginLogoUrl = \App\Services\LoginLogo::url())
        <form method="POST" action="{{ route('billing-settings.login-screen') }}" id="login-screen-form" enctype="multipart/form-data"
            data-name="{{ $settings->business_name }}"
            data-slug="{{ \Illuminate\Support\Str::slug((string) $settings->business_name) ?: 'macbilling' }}">
            @csrf
            @method('PUT')

            <details class="settings-section settings-menu" {{ $errors->hasAny(['login_headline', 'login_tagline', 'login_points', 'login_form_title', 'login_message', 'login_accent', 'theme', 'login_label', 'login_placeholder', 'footer', 'help_text', 'help_whatsapp', 'show_art', 'accent_hex', 'logo']) ? 'open' : '' }} aria-labelledby="login-screen-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                    <span class="settings-number" aria-hidden="true">09</span>
                    <div>
                        <h2 id="login-screen-heading">Tampilan login</h2>
                        <p>Logo, teks, tema, warna, footer, dan bantuan pada halaman masuk.</p>
                    </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

                <p class="settings-help">
                    Penanda yang tersedia:
                    @foreach(\App\Services\LoginScreen::PLACEHOLDERS as $marker)
                        <code>{{ $marker }}</code>
                    @endforeach
                    . Nama usaha diubah di <strong>Profil usaha</strong> di bagian atasnya.
                </p>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-logo">Logo</label>
                    <p style="display:flex;align-items:center;gap:10px;margin:0 0 8px">
                        @if($loginLogoUrl)
                            <img src="{{ $loginLogoUrl }}" alt="" style="max-height:48px;max-width:160px;object-fit:contain">
                            <span class="settings-help" style="margin:0">Logo kustom</span>
                        @else
                            <span class="settings-help" style="margin:0">Ikon bawaan</span>
                        @endif
                    </p>
                    <input id="login-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp">
                    <p class="settings-help">PNG, JPG, atau WebP, minimal 32 x 32 piksel, maksimal 1 MB. SVG tidak diizinkan. Kosongkan jika tidak ingin mengganti logo. Logo tampil di kotak 42 piksel di kiri atas halaman login.</p>
                    @if($loginLogoUrl)
                        <input type="hidden" name="remove_logo" value="0">
                        <label style="display:flex;gap:8px;align-items:center;margin-top:8px">
                            <input type="checkbox" name="remove_logo" value="1"> Hapus logo dan pakai ikon bawaan
                        </label>
                    @endif
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-headline">Judul utama</label>
                    <input id="login-headline" name="login_headline" required maxlength="100"
                        value="{{ old('login_headline', $loginForm['headline']) }}">
                    <p class="settings-help">Apit kata yang ingin ditebalkan dengan tanda bintang, misalnya <code>*jaringan*</code>.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-tagline">Tagline</label>
                    <input id="login-tagline" name="login_tagline" required maxlength="80"
                        value="{{ old('login_tagline', $loginForm['tagline']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-points">Poin keunggulan</label>
                    <textarea id="login-points" name="login_points" rows="4" required maxlength="400">{{ old('login_points', implode("\n", (array) $loginForm['points'])) }}</textarea>
                    <p class="settings-help">Satu poin per baris, maksimal 4 baris dan 60 karakter per baris.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-form-title">Judul form</label>
                    <input id="login-form-title" name="login_form_title" required maxlength="40"
                        value="{{ old('login_form_title', $loginForm['form_title']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-message">Pesan sebelum login</label>
                    <input id="login-message" name="login_message" required maxlength="100"
                        value="{{ old('login_message', $loginForm['message']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-label">Label isian login</label>
                    <input id="login-label" name="login_label" required maxlength="60"
                        value="{{ old('login_label', $loginForm['login_label']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-placeholder">Placeholder isian login</label>
                    <input id="login-placeholder" name="login_placeholder" required maxlength="80"
                        value="{{ old('login_placeholder', $loginForm['login_placeholder']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-accent">Warna aksen</label>
                    <select id="login-accent" name="login_accent" required>
                        @foreach(\App\Services\LoginScreen::ACCENTS as $key => $accent)
                            <option value="{{ $key }}" @selected(old('login_accent', $loginForm['accent']) === $key)>{{ $accent['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="settings-help">Mengubah warna tombol, fokus isian, dan latar panel kiri, di mode terang maupun gelap.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-hex">Warna aksen bebas (opsional)</label>
                    <div style="display:flex;gap:10px;align-items:center">
                        <input type="color" id="login-hex-color" value="{{ old('accent_hex', $loginForm['accent_hex']) ?: '#0f766e' }}" aria-label="Pilih warna" style="width:48px;height:38px;padding:2px">
                        <input id="login-hex" name="accent_hex" maxlength="7" placeholder="#0f766e" value="{{ old('accent_hex', $loginForm['accent_hex']) }}" style="max-width:140px">
                    </div>
                    <p class="settings-help">Format #RRGGBB. Jika diisi, warna ini menggantikan preset di atas. Kosongkan untuk memakai preset. Warna yang terlalu terang untuk tombol berteks putih (kontras di bawah 4,5:1) ditolak.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-theme">Tema bawaan</label>
                    <select id="login-theme" name="theme" required>
                        @foreach(\App\Services\LoginScreen::THEMES as $key => $label)
                            <option value="{{ $key }}" @selected(old('theme', $loginForm['theme']) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="settings-help">Berlaku untuk pengunjung yang belum memilih tema. Pilihan yang tersimpan di browser tetap diutamakan.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-footer">Teks footer</label>
                    <input id="login-footer" name="footer" maxlength="120" value="{{ old('footer', $loginForm['footer']) }}">
                    <p class="settings-help">Kosongkan untuk memakai bawaan: © tahun dan nama usaha.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-wa">Nomor WhatsApp bantuan</label>
                    <input id="login-wa" name="help_whatsapp" maxlength="20" inputmode="tel" placeholder="0812xxxxxxx" value="{{ old('help_whatsapp', $loginForm['help_whatsapp']) }}">
                    <p class="settings-help">Kosongkan untuk menyembunyikan tautan bantuan di halaman login.</p>
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <label for="login-help">Teks tautan bantuan</label>
                    <input id="login-help" name="help_text" maxlength="60" value="{{ old('help_text', $loginForm['help_text']) }}">
                </div>

                <div class="settings-field" style="margin-top:18px">
                    <input type="hidden" name="show_art" value="0">
                    <label style="display:flex;gap:8px;align-items:center">
                        <input type="checkbox" name="show_art" value="1" @checked((string) old('show_art', (int) $loginForm['show_art']) === '1')>
                        Tampilkan ilustrasi jaringan dan gelombang
                    </label>
                </div>

                <p class="settings-help" style="margin-top:18px">Pratinjau (mengikuti tema yang sedang dipakai):</p>
                <style>
                    .lgp{display:grid;grid-template-columns:1.15fr 1fr;min-height:250px;border:1px solid var(--ui-line);border-radius:12px;overflow:hidden;font-size:12px;color:var(--ui-text)}
                    .lgp-hero{padding:18px 16px;background:var(--pv-art);display:flex;flex-direction:column;gap:8px}
                    .lgp-brand{display:flex;align-items:center;gap:8px;font-weight:700;font-size:13px}
                    .lgp-mark{width:22px;height:22px;border-radius:7px;border:1px solid var(--ui-line);background:var(--ui-surface-soft);display:inline-block;position:relative}
                    .lgp-mark::after{content:"";position:absolute;inset:6px;border-radius:50%;background:var(--pv-accent)}
                    .lgp-h{font-size:17px;font-weight:700;line-height:1.25;margin-top:8px}
                    .lgp-h b{color:var(--pv-accent)}
                    .lgp-lead{color:var(--ui-muted);line-height:1.5}
                    .lgp-list{list-style:none;margin:6px 0 0;padding:0;display:grid;gap:5px}
                    .lgp-list li{display:flex;gap:6px;align-items:flex-start}
                    .lgp-list i{font-style:normal;color:var(--pv-accent);font-weight:700}
                    .lgp-panel{display:grid;place-items:center;padding:14px;background:var(--ui-bg)}
                    .lgp-card{width:100%;display:grid;gap:7px;padding:14px;border:1px solid var(--ui-line);border-radius:10px;background:var(--ui-surface)}
                    .lgp-card strong{font-size:14px}
                    .lgp-card small{color:var(--ui-muted);font-size:11px}
                    .lgp-field{height:24px;border:1px solid var(--ui-line-strong);border-radius:6px;background:var(--ui-input)}
                    .lgp-btn{display:grid;place-items:center;height:28px;border-radius:7px;background:var(--pv-primary);color:#fff;font-weight:600}
                    @media(max-width:560px){.lgp{grid-template-columns:1fr}}
                </style>
                <div class="lgp" id="login-preview" aria-live="polite">
                    <div class="lgp-hero">
                        <div class="lgp-brand"><span class="lgp-mark"></span><span id="pv-name"></span></div>
                        <div class="lgp-h" id="pv-head"></div>
                        <div class="lgp-lead" id="pv-tag"></div>
                        <ul class="lgp-list" id="pv-points"></ul>
                    </div>
                    <div class="lgp-panel">
                        <div class="lgp-card">
                            <strong id="pv-form"></strong>
                            <small id="pv-msg"></small>
                            <span class="lgp-field"></span>
                            <span class="lgp-field"></span>
                            <span class="lgp-btn">Masuk</span>
                        </div>
                    </div>
                </div>

                <div class="settings-save-row">
                    <p>Pratinjau hanya perkiraan. Hasil akhir terlihat di halaman login.</p>
                    <div>
                        <button class="settings-save settings-save-secondary" type="submit" name="reset" value="1" formnovalidate
                            onclick="return confirm('Kembalikan tampilan login ke bawaan?')">Kembalikan bawaan</button>
                        <button class="settings-save" type="submit">Simpan tampilan login</button>
                    </div>
                </div>
            </div>
            </details>
        </form>

        <script>
        (function () {
            var f = document.getElementById('login-screen-form');
            if (!f) return;
            var ACC = @json(\App\Services\LoginScreen::ACCENTS);
            var HEX = /^#[0-9a-fA-F]{6}$/;
            var pv = document.getElementById('login-preview');
            var name = f.dataset.name, slug = f.dataset.slug;
            var colorIn = document.getElementById('login-hex-color');
            var hexIn = document.getElementById('login-hex');
            function sub(t) { return t.replace(/\{nama\}/g, name).replace(/\{slug\}/g, slug); }
            function val(n) { return f.elements[n].value; }
            function esc(t) {
                return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }
            function render() {
                var mode = document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
                var hex = val('accent_hex');
                if (HEX.test(hex)) {
                    pv.style.setProperty('--pv-accent', mode === 'dark' ? 'color-mix(in srgb, ' + hex + ' 45%, #fff)' : hex);
                    pv.style.setProperty('--pv-primary', hex);
                    pv.style.setProperty('--pv-art', mode === 'dark'
                        ? 'radial-gradient(ellipse at 45% 42%, color-mix(in srgb, ' + hex + ' 30%, #0b1a2c) 0%, #0b1a2c 48%, #091321 90%)'
                        : 'radial-gradient(ellipse at 45% 42%, color-mix(in srgb, ' + hex + ' 18%, #fff) 0%, color-mix(in srgb, ' + hex + ' 10%, #fff) 48%, #f1f6fb 90%)');
                } else {
                    var p = (ACC[val('login_accent')] || ACC.teal)[mode];
                    pv.style.setProperty('--pv-accent', p[0]);
                    pv.style.setProperty('--pv-primary', p[1]);
                    pv.style.setProperty('--pv-art', 'radial-gradient(ellipse at 45% 42%,' + p[4] + ' 0%,' + p[5] + ' 48%,' + p[6] + ' 90%)');
                }
                document.getElementById('pv-name').textContent = name;
                document.getElementById('pv-head').innerHTML = esc(sub(val('login_headline'))).replace(/\*(.+?)\*/g, '<b>$1</b>');
                document.getElementById('pv-tag').textContent = sub(val('login_tagline'));
                document.getElementById('pv-form').textContent = sub(val('login_form_title'));
                document.getElementById('pv-msg').textContent = sub(val('login_message'));
                var list = document.getElementById('pv-points');
                list.innerHTML = '';
                val('login_points').split(/\r?\n/).map(function (s) { return s.trim(); })
                    .filter(Boolean).slice(0, 4).forEach(function (s) {
                        var li = document.createElement('li');
                        li.innerHTML = '<i>&#10003;</i>';
                        li.appendChild(document.createTextNode(sub(s)));
                        list.appendChild(li);
                    });
            }
            colorIn.addEventListener('input', function () { hexIn.value = colorIn.value; });
            hexIn.addEventListener('input', function () {
                if (HEX.test(hexIn.value)) { colorIn.value = hexIn.value; }
            });
            f.addEventListener('input', render);
            f.addEventListener('change', render);
            f.addEventListener('invalid', function (event) {
                var holder = event.target.closest('details');
                if (holder) holder.open = true;
            }, true);
            new MutationObserver(render).observe(document.documentElement, {attributes: true, attributeFilter: ['data-theme']});
            render();
        })();
        </script>

        <details class="settings-section settings-menu settings-danger" {{ $errors->hasAny(['confirmation', 'password']) ? 'open' : '' }} aria-labelledby="reset-heading">
                <summary class="settings-menu-summary">
                    <div class="settings-section-heading">
                <span class="settings-number" aria-hidden="true">10</span>
                <div>
                    <h2 id="reset-heading">Reset data billing</h2>
                    <p>Kosongkan router, paket, pelanggan, tagihan, pembayaran, dan pengeluaran. Pengguna, wilayah, dan pengaturan di atas tidak diubah.</p>
                </div>
                    </div>
                </summary>
                <div class="settings-menu-body">

            <table class="settings-counts">
                <tbody>
                    @foreach(\App\Services\BillingReset::counts() as $table => $count)
                        <tr>
                            <td><code>{{ $table }}</code></td>
                            <td class="settings-count-value">{{ number_format($count, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="settings-help">Hanya database aplikasi yang dikosongkan. Akun PPPoE di MikroTik tidak diubah. Tindakan ini tidak bisa dibatalkan, jadi cadangkan database dan catat data router serta paket lebih dulu.</p>

            @if(! config('billing_reset.enabled'))
                <p class="settings-help" style="margin-top:18px">
                    Fitur dimatikan. Set <code>BILLING_RESET_ENABLED=true</code> di <code>.env</code>,
                    jalankan <code>php artisan config:clear</code>, lalu muat ulang halaman ini.
                </p>
            @else
                <form method="POST" action="{{ route('data-reset.destroy') }}"
                    onsubmit="return confirm('Semua data billing akan dihapus permanen. Lanjutkan?')">
                    @csrf
                    @method('DELETE')

                    <div class="settings-field" style="margin-top:18px">
                        <label for="reset-confirmation">Ketik KOSONGKAN</label>
                        <input id="reset-confirmation" name="confirmation" type="text" required autocomplete="off">
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="reset-password">Kata sandi Anda</label>
                        <input id="reset-password" name="password" type="password" required autocomplete="current-password">
                    </div>

                    <div class="settings-save-row">
                        <p>Hanya super admin yang bisa melakukan ini.</p>
                        <button class="settings-save settings-save-danger" type="submit">Kosongkan semua data</button>
                    </div>
                </form>
            @endif
        </div>
            </details>

        <script>
        (function () {
            var items = Array.prototype.slice.call(document.querySelectorAll('details.settings-menu'));

            items.forEach(function (item) {
                item.querySelector('.settings-menu-summary').addEventListener('click', function () {
                    if (item.open) return;
                    items.forEach(function (other) {
                        if (other !== item) other.open = false;
                    });
                });
            });

            var form = document.querySelector('.settings-page > form');
            if (form) {
                form.addEventListener('invalid', function (event) {
                    var holder = event.target.closest('details');
                    if (holder) holder.open = true;
                }, true);
            }
        })();
        </script>
        @php($pay = \App\Services\PaymentSettings::summary())
        <details class="settings-section settings-menu" {{ $errors->hasAny(['payment_gateway', 'midtrans_mode', 'midtrans_server_key', 'midtrans_signature_key']) ? 'open' : '' }} aria-labelledby="payments-heading">
            <summary class="settings-menu-summary">
                <div class="settings-section-heading">
                <span class="settings-number" aria-hidden="true">10</span>
                <div>
                    <h2 id="payments-heading">Integrasi pembayaran</h2>
                    <p>Gateway portal pelanggan, mode, dan kunci API Midtrans.</p>
                </div>
                </div>
            </summary>
            <div class="settings-menu-body">

                <form method="POST" action="{{ route('billing-settings.payments') }}" autocomplete="off">
                    @csrf
                    @method('PUT')

                    <div class="settings-field" style="margin-top:18px">
                        <label for="payment-gateway">Gateway pembayaran</label>
                        <select id="payment-gateway" name="payment_gateway" required>
                            @foreach(\App\Services\PaymentSettings::GATEWAYS as $key => $label)
                                <option value="{{ $key }}" @selected(old('payment_gateway', $pay['gateway']) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="settings-help">Dipakai portal pelanggan. Sumber saat ini: {{ $pay['gateway_source'] }}.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="midtrans-mode">Mode Midtrans</label>
                        <select id="midtrans-mode" name="midtrans_mode" required>
                            @foreach(\App\Services\PaymentSettings::MODES as $key => $label)
                                <option value="{{ $key }}" @selected(old('midtrans_mode', $pay['mode']) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="settings-help">Sandbox memakai kunci berawalan <code>SB-</code>. Sumber saat ini: {{ $pay['mode_source'] }}.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="midtrans-server-key">Server Key Midtrans</label>
                        <input id="midtrans-server-key" name="midtrans_server_key" type="password"
                            autocomplete="new-password" maxlength="200" spellcheck="false"
                            placeholder="Kosongkan untuk memakai kunci yang sudah ada">
                        <p class="settings-help">
                            Tersimpan: {{ $pay['server_hint'] ?? 'belum ada' }} (sumber: {{ $pay['server_source'] }}).
                            Kunci tidak pernah ditampilkan ulang.
                        </p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="midtrans-signature-key">Signature Key (opsional)</label>
                        <input id="midtrans-signature-key" name="midtrans_signature_key" type="password"
                            autocomplete="new-password" maxlength="200" spellcheck="false"
                            placeholder="Kosongkan untuk memakai kunci yang sudah ada">
                        <p class="settings-help">
                            Tersimpan: {{ $pay['signature_hint'] ?? 'belum ada' }} (sumber: {{ $pay['signature_source'] }}).
                            Bila kosong, Server Key dipakai untuk memverifikasi notifikasi.
                        </p>
                    </div>

                    <p class="settings-help" style="margin-top:18px">
                        URL notifikasi pembayaran untuk dashboard Midtrans:
                        @if($pay['webhook_url'])
                            <code>{{ $pay['webhook_url'] }}</code>
                        @else
                            jalankan <code>php artisan route:list --path=webhooks</code> untuk melihatnya.
                        @endif
                        Perubahan gateway, mode, atau kunci ditolak selama masih ada pembayaran pelanggan yang menunggu.
                    </p>

                    <div class="settings-save-row">
                        <p>Gateway dan mode berlaku segera setelah disimpan.</p>
                        <div>
                            @if($pay['has_stored'])
                                <button class="settings-save settings-save-secondary" type="submit" name="reset" value="1" formnovalidate
                                    onclick="return confirm('Kembalikan integrasi pembayaran ke nilai .env?')">Kembalikan ke .env</button>
                            @endif
                            <button class="settings-save" type="submit">Simpan integrasi</button>
                        </div>
                    </div>
                </form>

@php($feeOv = \App\Services\PaymentSettings::feeOverrides())
@php($cfgChannels = collect(config('midtrans.channels')))
<form method="POST" action="{{ route('billing-settings.payment-fees') }}" style="margin-top:28px" autocomplete="off">
    @csrf
    <h3>Biaya admin pelanggan</h3>
    <p class="settings-help">Biaya = persen dari total bayar + biaya tetap. Kosongkan kedua isian untuk memakai nilai bawaan (.env). Berlaku untuk pembayaran baru.</p>
    @foreach(\App\Services\PaymentSettings::FEE_GROUPS as $key => $label)
        @php($first = $cfgChannels->firstWhere('method', $key) ?? [])
        <div class="settings-field" style="margin-top:14px">
            <label>{{ $label }}</label>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <input name="fees[{{ $key }}][percent]" type="number" step="0.01" min="0" max="20"
                    value="{{ old("fees.$key.percent", $feeOv[$key]['percent'] ?? '') }}"
                    placeholder="Persen, bawaan {{ $first['fee_percent'] ?? 0 }}">
                <input name="fees[{{ $key }}][flat]" type="number" step="1" min="0" max="100000"
                    value="{{ old("fees.$key.flat", $feeOv[$key]['flat'] ?? '') }}"
                    placeholder="Tetap Rp, bawaan {{ $first['fee_flat'] ?? 0 }}">
            </div>
            @error("fees.$key.percent")<p class="settings-help" style="color:#b91c1c">{{ $message }}</p>@enderror
            @error("fees.$key.flat")<p class="settings-help" style="color:#b91c1c">{{ $message }}</p>@enderror
        </div>
    @endforeach
    <button type="submit" class="btn">Simpan biaya admin</button>
</form>


                <form method="POST" action="{{ route('billing-settings.payments.test') }}" style="margin-top:12px">
                    @csrf
                    <button class="settings-save settings-save-secondary" type="submit">Tes koneksi Midtrans</button>
                    <p class="settings-help">Menguji kunci yang sudah tersimpan. Simpan dulu bila baru mengisi kunci.</p>
                </form>
            </div>
        </details>

    </main>

    @include('partials.billing-launcher')

    <script src="{{ asset('js/billing-launcher.js') }}?v={{ filemtime(public_path('js/billing-launcher.js')) }}" defer></script>
</body>
</html>
