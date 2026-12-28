@php($loginForm = \App\Services\LoginScreen::raw($settings->getAttribute('login_screen')))
@php($loginLogoUrl = \App\Services\LoginLogo::url())
<form method="POST" action="{{ route('billing-settings.login-screen') }}" id="login-screen-form" enctype="multipart/form-data"
    data-name="{{ $settings->business_name }}"
    data-slug="{{ \Illuminate\Support\Str::slug((string) $settings->business_name) ?: 'macbilling' }}">
    @csrf
    @method('PUT')

    <details class="settings-section settings-menu" {{ $errors->hasAny(['login_headline', 'login_tagline', 'login_points', 'login_form_title', 'login_message', 'login_accent', 'theme', 'login_label', 'login_placeholder', 'footer', 'help_text', 'help_whatsapp', 'show_art', 'accent_hex', 'logo', 'logo_fit', 'logo_zoom', 'logo_shift_x', 'logo_shift_y', 'logo_bg']) ? 'open' : '' }} aria-labelledby="login-screen-heading">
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
                    <img src="{{ $loginLogoUrl }}" alt="" width="48" height="48" style="object-fit:contain;border-radius:8px">
                    <span class="settings-help" style="margin:0">Logo kustom</span>
                @else
                    <span class="settings-help" style="margin:0">Ikon bawaan</span>
                @endif
            </p>
            <input id="login-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp">
            <p class="settings-help">PNG, JPG, atau WebP, minimal 32 x 32 piksel, maksimal 1 MB. SVG tidak diizinkan. Gambar dipotong menjadi persegi sesuai pengaturan di bawah. Kosongkan jika tidak ingin mengganti logo; pengaturan potong hanya berlaku saat mengunggah gambar.</p>

            <div style="margin-top:12px">
                <canvas id="logo-canvas" width="128" height="128"
                    style="width:128px;height:128px;border:1px solid #8884;border-radius:8px;background:repeating-conic-gradient(#8883 0% 25%, transparent 0% 50%) 50% / 16px 16px"></canvas>
                <div style="display:grid;gap:10px;margin-top:12px;max-width:360px">
                    <label>Mode
                        <select name="logo_fit" id="logo-fit">
                            <option value="contain" @selected(old('logo_fit', 'contain') === 'contain')>Pas semua (tidak terpotong)</option>
                            <option value="cover" @selected(old('logo_fit') === 'cover')>Potong tengah (isi penuh)</option>
                        </select>
                    </label>
                    <label>Zoom <output id="logo-zoom-out">1,00×</output>
                        <input type="range" name="logo_zoom" id="logo-zoom" min="0.5" max="3" step="0.05" value="{{ old('logo_zoom', 1) }}">
                    </label>
                    <label>Geser horizontal <output id="logo-x-out">0%</output>
                        <input type="range" name="logo_shift_x" id="logo-x" min="-50" max="50" step="1" value="{{ old('logo_shift_x', 0) }}">
                    </label>
                    <label>Geser vertikal <output id="logo-y-out">0%</output>
                        <input type="range" name="logo_shift_y" id="logo-y" min="-50" max="50" step="1" value="{{ old('logo_shift_y', 0) }}">
                    </label>
                    <label>Latar
                        <select name="logo_bg" id="logo-bg">
                            <option value="transparent" @selected(old('logo_bg', 'transparent') === 'transparent')>Transparan</option>
                            <option value="white" @selected(old('logo_bg') === 'white')>Putih</option>
                        </select>
                    </label>
                </div>
            </div>

            @if($loginLogoUrl)
                <input type="hidden" name="remove_logo" value="0">
                <label style="display:flex;gap:8px;align-items:center;margin-top:12px">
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

(function () {
    var file = document.getElementById('login-logo');
    if (!file) return;
    var form = file.form, c = document.getElementById('logo-canvas'), ctx = c.getContext('2d'), S = c.width, img = null;
    function v(n) { return form.elements[n].value; }
    function draw() {
        ctx.clearRect(0, 0, S, S);
        if (v('logo_bg') === 'white') { ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, S, S); }
        if (!img) return;
        var w = img.naturalWidth, h = img.naturalHeight, z = parseFloat(v('logo_zoom')) || 1;
        var base = v('logo_fit') === 'cover' ? Math.max(S / w, S / h) : Math.min(S / w, S / h);
        var dw = w * base * z, dh = h * base * z;
        var dx = (S - dw) / 2 + (parseFloat(v('logo_shift_x')) || 0) / 100 * S;
        var dy = (S - dh) / 2 + (parseFloat(v('logo_shift_y')) || 0) / 100 * S;
        ctx.drawImage(img, dx, dy, dw, dh);
    }
    function labels() {
        document.getElementById('logo-zoom-out').textContent = (parseFloat(v('logo_zoom')) || 1).toFixed(2).replace('.', ',') + '×';
        document.getElementById('logo-x-out').textContent = v('logo_shift_x') + '%';
        document.getElementById('logo-y-out').textContent = v('logo_shift_y') + '%';
    }
    file.addEventListener('change', function () {
        var picked = file.files && file.files[0];
        if (!picked) { img = null; draw(); return; }
        var u = URL.createObjectURL(picked), i = new Image();
        i.onload = function () { img = i; draw(); URL.revokeObjectURL(u); };
        i.src = u;
    });
    form.addEventListener('input', function () { labels(); draw(); });
    form.addEventListener('change', function () { labels(); draw(); });
    labels(); draw();
})();
</script>
