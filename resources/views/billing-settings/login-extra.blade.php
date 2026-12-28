<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.favicon')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1425">
    <link rel="manifest" href="/manifest.webmanifest">
    @auth<script src="/js/idle-lock.js?v=2" defer></script>@endauth
    <title>Tampilan login lanjutan | Pengaturan</title>

    @foreach(['billing-settings', 'billing-theme', 'billing-page-header', 'billing-launcher', 'billing-network-header'] as $stylesheet)
        <link rel="stylesheet"
            href="{{ asset('css/'.$stylesheet.'.css') }}?v={{ filemtime(public_path('css/'.$stylesheet.'.css')) }}">
    @endforeach

    <script src="{{ asset('js/billing-theme.js') }}?v={{ filemtime(public_path('js/billing-theme.js')) }}"></script>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'Tampilan login'])

    <main class="settings-page">
        <div class="settings-heading">
            <span class="settings-eyebrow">PREFERENSI BILLING</span>
            <h1>Tampilan login lanjutan</h1>
            <p>Logo, tema, warna bebas, isian, footer, dan tautan bantuan. Teks utama dan preset warna ada di <a href="{{ route('billing-settings.index') }}">Pengaturan</a>, bagian Tampilan login.</p>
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

        <form method="POST" action="{{ route('billing-settings.login-logo') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <section class="settings-section">
                <div class="settings-menu-body">
                    <h2>Logo</h2>
                    <div class="settings-field" style="margin-top:18px">
                        <label>Sedang dipakai</label>
                        <p style="display:flex;align-items:center;gap:10px;margin:0">
                            @if($logoUrl)
                                <img src="{{ $logoUrl }}" alt="" style="max-height:48px;max-width:160px;object-fit:contain">
                                <span class="settings-help" style="margin:0">Logo kustom</span>
                            @else
                                <span class="settings-help" style="margin:0">Ikon bawaan</span>
                            @endif
                        </p>
                    </div>
                    <div class="settings-field" style="margin-top:18px">
                        <label for="logo-file">Unggah logo baru</label>
                        <input id="logo-file" name="logo" type="file" accept="image/png,image/jpeg,image/webp" required>
                        <p class="settings-help">PNG, JPG, atau WebP, minimal 32 x 32 piksel, maksimal 1 MB. SVG tidak diizinkan. Gambar diproses ulang dan dikecilkan hingga 512 piksel. Logo tampil di kotak 42 piksel di kiri atas halaman login.</p>
                    </div>
                    <div class="settings-save-row">
                        <p>Logo hanya dipakai di halaman login.</p>
                        <div>
                            @if($logoUrl)
                                <button class="settings-save settings-save-secondary" type="submit" name="reset" value="1" formnovalidate
                                    onclick="return confirm('Kembalikan logo ke ikon bawaan?')">Kembalikan bawaan</button>
                            @endif
                            <button class="settings-save" type="submit">Simpan logo</button>
                        </div>
                    </div>
                </div>
            </section>
        </form>

        <form method="POST" action="{{ route('billing-settings.login-extra.update') }}">
            @csrf
            @method('PUT')
            <section class="settings-section">
                <div class="settings-menu-body">
                    <h2>Tampilan dan teks</h2>
                    <p class="settings-help">
                        Penanda yang tersedia:
                        @foreach(\App\Services\LoginScreen::PLACEHOLDERS as $marker)
                            <code>{{ $marker }}</code>
                        @endforeach
                    </p>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-theme">Tema bawaan</label>
                        <select id="x-theme" name="theme" required>
                            @foreach(\App\Services\LoginScreen::THEMES as $key => $label)
                                <option value="{{ $key }}" @selected(old('theme', $form['theme']) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="settings-help">Berlaku untuk pengunjung yang belum memilih tema. Pilihan tersimpan di browser tetap diutamakan.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-hex">Warna aksen bebas (opsional)</label>
                        <div style="display:flex;gap:10px;align-items:center">
                            <input type="color" id="x-color" value="{{ old('accent_hex', $form['accent_hex']) ?: '#0f766e' }}" aria-label="Pilih warna" style="width:48px;height:38px;padding:2px">
                            <input id="x-hex" name="accent_hex" maxlength="7" placeholder="#0f766e" value="{{ old('accent_hex', $form['accent_hex']) }}" style="max-width:140px">
                        </div>
                        <p class="settings-help">Format #RRGGBB. Jika diisi, warna ini menggantikan preset. Kosongkan untuk memakai preset. Warna yang terlalu terang untuk tombol berteks putih (kontras di bawah 4,5:1) ditolak.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-label">Label isian login</label>
                        <input id="x-label" name="login_label" required maxlength="60" value="{{ old('login_label', $form['login_label']) }}">
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-placeholder">Placeholder isian login</label>
                        <input id="x-placeholder" name="login_placeholder" required maxlength="80" value="{{ old('login_placeholder', $form['login_placeholder']) }}">
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-footer">Teks footer</label>
                        <input id="x-footer" name="footer" maxlength="120" value="{{ old('footer', $form['footer']) }}">
                        <p class="settings-help">Kosongkan untuk memakai bawaan: © tahun dan nama usaha.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-wa">Nomor WhatsApp bantuan</label>
                        <input id="x-wa" name="help_whatsapp" maxlength="20" inputmode="tel" placeholder="0812xxxxxxx" value="{{ old('help_whatsapp', $form['help_whatsapp']) }}">
                        <p class="settings-help">Kosongkan untuk menyembunyikan tautan bantuan di halaman login.</p>
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <label for="x-help">Teks tautan bantuan</label>
                        <input id="x-help" name="help_text" maxlength="60" value="{{ old('help_text', $form['help_text']) }}">
                    </div>

                    <div class="settings-field" style="margin-top:18px">
                        <input type="hidden" name="show_art" value="0">
                        <label style="display:flex;gap:8px;align-items:center">
                            <input type="checkbox" name="show_art" value="1" @checked((string) old('show_art', (int) $form['show_art']) === '1')>
                            Tampilkan ilustrasi jaringan dan gelombang
                        </label>
                    </div>

                    <div class="settings-save-row">
                        <p>Perubahan langsung berlaku di halaman login.</p>
                        <button class="settings-save" type="submit">Simpan pengaturan</button>
                    </div>
                </div>
            </section>
        </form>

        <p class="settings-footnote"><a href="{{ route('billing-settings.index') }}">Kembali ke Pengaturan</a></p>
    </main>

    <script>
    (function () {
        var color = document.getElementById('x-color');
        var hex = document.getElementById('x-hex');
        color.addEventListener('input', function () { hex.value = color.value; });
        hex.addEventListener('input', function () {
            if (/^#[0-9a-fA-F]{6}$/.test(hex.value)) { color.value = hex.value; }
        });
    })();
    </script>
</body>
</html>
