@php
    $screen = \App\Services\LoginScreen::forLogin();
    $businessName = $screen['name'];
    $cssPath = public_path('css/billing-theme.css');
    $cssVersion = is_file($cssPath) ? filemtime($cssPath) : 1;
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="{{ $screen['theme'] === 'light' ? 'light' : 'dark' }}">
<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="facebook-domain-verification" content="cndxnywl1mlrhoqfqqi2m563wc8uni" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $screen['theme'] === 'light' ? '#f1f6fb' : '#0b1425' }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Masuk | {{ $businessName }}</title>
    <script>
        try {
            var t = localStorage.getItem('billing-theme');
            if (t !== 'light' && t !== 'dark') {
                var d = @json($screen['theme']);
                t = d === 'auto'
                    ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
                    : (d === 'light' ? 'light' : 'dark');
            }
            document.documentElement.dataset.theme = t;
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="{{ asset('css/billing-theme.css') }}?v={{ $cssVersion }}">
    <style>
        *{box-sizing:border-box}
        html,body{margin:0;min-height:100%}
        body.billing-login{min-height:100vh;min-height:100dvh;display:grid;grid-template-columns:1.15fr 1fr;font-family:"Segoe UI",system-ui,-apple-system,sans-serif;background:var(--ui-bg);color:var(--ui-text)}

        .lg-hero{position:relative;display:flex;flex-direction:column;justify-content:center;padding:56px;overflow:hidden;background:var(--ui-login-art);border-right:1px solid var(--ui-line);color:var(--ui-text)}
        .lg-brand{position:absolute;top:14px;left:14px;height:38px;display:flex;align-items:center;gap:10px;font-size:18px;font-weight:700;line-height:1}
        .lg-mark{display:grid;place-items:center;width:38px;height:38px;border-radius:10px;background:var(--ui-surface);border:1px solid var(--ui-line);color:var(--ui-accent);overflow:hidden}
        .lg-mark img{width:100%;height:100%;object-fit:contain;padding:4px}
        .lg-hero h1{position:relative;margin:0;max-width:520px;font-size:clamp(30px,3.8vw,48px);line-height:1.12;font-weight:700;letter-spacing:-.5px}
        .lg-hero h1 b{color:var(--ui-accent)}
        .lg-hero p.lead{position:relative;margin:8px 0 0;max-width:460px;line-height:1.65;color:var(--ui-muted)}
        .lg-list{position:relative;display:grid;gap:14px;margin:0;padding:0;list-style:none}
        .lg-list li{display:flex;align-items:center;gap:12px;font-size:15px}
        .lg-list i{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;border:1px solid var(--ui-line);background:color-mix(in srgb,var(--ui-accent) 12%,transparent);color:var(--ui-accent);font-style:normal;font-weight:700;font-size:14px}
        .lg-net{position:absolute;right:-40px;top:40px;width:340px;opacity:.5;pointer-events:none}
        .lg-net .l{stroke:var(--ui-accent);stroke-width:1.2;stroke-dasharray:5 7;opacity:.6;animation:lg-dash 4s linear infinite}
        .lg-net .n{fill:var(--ui-bg);stroke:var(--ui-accent);stroke-width:2}
        .lg-wave{position:absolute;left:0;right:0;bottom:-2px;width:100%;height:160px;color:var(--ui-accent);opacity:.12;pointer-events:none}
        @keyframes lg-dash{to{stroke-dashoffset:-48}}

        .lg-panel{display:grid;place-items:center;padding:40px 24px;background:var(--ui-bg)}
        .lg-card{width:min(390px,100%);padding:34px 30px;border:1px solid var(--ui-line);border-radius:18px;background:var(--ui-surface);box-shadow:var(--ui-shadow-card)}
        .lg-card h2{margin:0;font-size:26px;font-weight:700}
        .lg-sub{margin:6px 0 22px;font-size:14px;color:var(--ui-muted)}
        .lg-card label.lg-label{display:block;margin:16px 0 6px;font-size:13px;font-weight:600;color:var(--ui-text)}
        .lg-card input.lg-input{width:100%;padding:13px 14px;border:1px solid var(--ui-line-strong);border-radius:10px;background:var(--ui-input);color:var(--ui-text);font-size:15px;outline:0}
        .lg-card input.lg-input[aria-invalid=true]{border-color:var(--ui-danger)}
        .lg-field{position:relative}
        .lg-field input.lg-input{padding-right:78px}
        .lg-toggle{position:absolute;right:8px;top:50%;transform:translateY(-50%);padding:6px 8px;border:0;border-radius:8px;background:none;color:var(--ui-accent);font:600 13px inherit;cursor:pointer}
        .lg-toggle:hover{background:var(--ui-surface-hover)}
        .lg-caps{display:none;margin-top:8px;font-size:12px;color:var(--ui-danger)}
        .lg-caps.on{display:block}
        .lg-row{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:16px 0 22px;font-size:13px;color:var(--ui-muted)}
        .lg-row label{display:flex;align-items:center;gap:8px;cursor:pointer;color:var(--ui-muted)}
        .lg-row input{accent-color:var(--ui-primary)}
        .lg-row a{color:var(--ui-accent);font-weight:600;text-decoration:none}
        .lg-row a:hover{text-decoration:underline}
        .lg-submit{width:100%;padding:14px;border:1px solid var(--ui-primary-line);border-radius:10px;background:var(--ui-primary);color:var(--ui-on-primary);font-size:15px;font-weight:600;cursor:pointer;box-shadow:0 1px 0 rgb(255 255 255/12%) inset,0 2px 8px rgb(15 118 110/28%);transition:background .16s,border-color .16s,transform .16s}
        .lg-submit:hover{background:var(--ui-primary-hover);border-color:var(--ui-accent)}
        .lg-submit:active{transform:translateY(1px)}
        .lg-submit:disabled{opacity:var(--ui-disabled-opacity);cursor:wait}
        .lg-alert{margin:0 0 14px;padding:10px 12px;border:1px solid;border-left-width:4px;border-radius:10px;font-size:13px;line-height:1.5}
        .lg-alert.err{background:var(--ui-danger-bg);border-color:var(--ui-danger-line);color:var(--ui-danger)}
        .lg-alert.ok{background:var(--ui-success-bg);border-color:var(--ui-success-line);color:var(--ui-success)}
        .lg-help{margin:18px 0 0;text-align:center;font-size:13px}
        .lg-help a{color:var(--ui-accent);font-weight:600;text-decoration:none}
        .lg-help a:hover{text-decoration:underline}
        .lg-foot{margin:24px 0 0;text-align:center;font-size:12px;color:var(--ui-muted)}
        .lg-card button:focus-visible,.lg-row a:focus-visible,.lg-help a:focus-visible{outline:2px solid var(--ui-accent);outline-offset:3px}

        .lg-panel{align-content:center;gap:16px}
        .lg-points{padding:22px 26px}
        .lg-points .lg-list{gap:12px}
        .lg-points .lg-list li{font-size:14px;gap:10px;color:var(--ui-muted)}
        .lg-points .lg-list i{width:26px;height:26px;border-radius:8px;font-size:13px}
        @media(max-width:860px){
            body.billing-login{grid-template-columns:1fr}
            .lg-hero{padding:72px 28px 40px;border-right:0;border-bottom:1px solid var(--ui-line)}
            .lg-brand{left:14px}
            .lg-net{display:none}
        }
        @media(prefers-reduced-motion:reduce){
            .lg-net .l{animation:none}
            .lg-submit{transition:none}
        }
    </style>
    @include('partials.login-accent')
</head>
<body class="billing-login">
<section class="lg-hero" aria-label="{{ $businessName }}">
    <div class="lg-brand">
        <span class="lg-mark" aria-hidden="true">
            @if ($screen['logo_url'])
                <img src="{{ $screen['logo_url'] }}" alt="">
            @else
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5a10 10 0 0 1 14 0"/><path d="M8.2 15.7a5.5 5.5 0 0 1 7.6 0"/><circle cx="12" cy="19" r="1.2" fill="currentColor"/></svg>
            @endif
        </span>
        <span>{{ $businessName }}</span>
    </div>

    @if ($screen['show_art'])
        <svg class="lg-net" viewBox="0 0 340 260" aria-hidden="true">
            <g><line class="l" x1="60" y1="50" x2="170" y2="120"/><line class="l" x1="170" y1="120" x2="280" y2="60"/><line class="l" x1="170" y1="120" x2="120" y2="220"/><line class="l" x1="170" y1="120" x2="270" y2="200"/></g>
            <circle class="n" cx="60" cy="50" r="9"/><circle class="n" cx="170" cy="120" r="14"/><circle class="n" cx="280" cy="60" r="9"/><circle class="n" cx="120" cy="220" r="9"/><circle class="n" cx="270" cy="200" r="9"/>
        </svg>
    @endif

    <h1>{!! $screen['headline_html'] !!}</h1>
    <p class="lead">{{ $screen['tagline'] }}</p>

    @if ($screen['show_art'])
        <svg class="lg-wave" viewBox="0 0 1200 200" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0,120 C200,40 400,200 600,120 C800,40 1000,160 1200,80 L1200,200 L0,200Z"/></svg>
    @endif
</section>

<main class="lg-panel">
    <div class="lg-card">
        <h2>{{ $screen['form_title'] }}</h2>
        <p class="lg-sub">{{ $screen['message'] }}</p>

        @if (session('status'))
            <div class="lg-alert ok" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="lg-alert err" role="alert">
                @foreach ($errors->all() as $message)
                    <div>{{ $message }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" id="lgForm">
            @csrf

            <label class="lg-label" for="lgLogin">{{ $screen['login_label'] }}</label>
            <input class="lg-input" id="lgLogin" name="login" type="text" value="{{ old('login') }}"
                   placeholder="{{ $screen['login_placeholder'] }}" autocomplete="username"
                   autocapitalize="off" spellcheck="false" required autofocus
                   @if ($errors->any()) aria-invalid="true" @endif>

            <label class="lg-label" for="lgPass">Password</label>
            <div class="lg-field">
                <input class="lg-input" id="lgPass" name="password" type="password"
                       placeholder="Masukkan password" autocomplete="current-password" required
                       @if ($errors->any()) aria-invalid="true" @endif>
                <button type="button" class="lg-toggle" id="lgToggle" aria-controls="lgPass" aria-pressed="false">Lihat</button>
            </div>
            <div class="lg-caps" id="lgCaps" role="status">Caps Lock sedang aktif.</div>

            <div class="lg-row">
                <label><input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}> Ingat saya</label>
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}">Lupa password?</a>
                @endif
            </div>

            <button type="submit" class="lg-submit" id="lgSubmit">Masuk</button>
        </form>

        @if ($screen['help_url'] && $screen['help_text'] !== '')
            <p class="lg-help"><a href="{{ $screen['help_url'] }}" target="_blank" rel="noopener noreferrer">{{ $screen['help_text'] }}</a></p>
        @endif

        <p class="lg-foot">
            @if ($screen['footer'] !== '')
                {{ $screen['footer'] }}
            @else
                &copy; {{ date('Y') }} {{ $businessName }}
            @endif
        </p>
    </div>
    <div class="lg-card lg-points">
    <ul class="lg-list">
        @foreach ($screen['points'] as $point)
            <li><i>&#10003;</i>{{ $point }}</li>
        @endforeach
    </ul>
    </div>
</main>

<script src="{{ asset('js/billing-theme.js') }}?v={{ is_file(public_path('js/billing-theme.js')) ? filemtime(public_path('js/billing-theme.js')) : 1 }}" defer></script>
<script>
(function () {
    var pass = document.getElementById('lgPass');
    var toggle = document.getElementById('lgToggle');
    var caps = document.getElementById('lgCaps');
    var form = document.getElementById('lgForm');
    var submit = document.getElementById('lgSubmit');

    toggle.addEventListener('click', function () {
        var show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        toggle.textContent = show ? 'Sembunyi' : 'Lihat';
        toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
        pass.focus();
    });

    function checkCaps(e) {
        var on = e.getModifierState && e.getModifierState('CapsLock');
        caps.classList.toggle('on', !!on);
    }
    pass.addEventListener('keydown', checkCaps);
    pass.addEventListener('keyup', checkCaps);
    pass.addEventListener('blur', function () { caps.classList.remove('on'); });

    form.addEventListener('submit', function () {
        submit.disabled = true;
        submit.textContent = 'Memverifikasi...';
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            submit.disabled = false;
            submit.textContent = 'Masuk';
        }
    });
})();
</script>
</body>
</html>
