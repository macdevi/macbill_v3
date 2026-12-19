@php
    $displayName = $user->username ?? $user->name;
    $initial = mb_strtoupper(mb_substr((string) $displayName, 0, 1)) ?: '?';
    $cssPath = public_path('css/billing-theme.css');
    $cssVersion = is_file($cssPath) ? filemtime($cssPath) : 1;
    $jsPath = public_path('js/billing-theme.js');
    $jsVersion = is_file($jsPath) ? filemtime($jsPath) : 1;
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1425">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>Sesi dikunci | {{ config('app.name') }}</title>
    <script>
        try {
            var t = localStorage.getItem('billing-theme');
            document.documentElement.dataset.theme = (t === 'light' || t === 'dark') ? t : 'dark';
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="{{ asset('css/billing-theme.css') }}?v={{ $cssVersion }}">
    <style>
        *{box-sizing:border-box}
        html,body{margin:0;min-height:100%}
        body.billing-login{min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:24px;font-family:"Segoe UI",system-ui,-apple-system,sans-serif;background:var(--ui-login-art);color:var(--ui-text)}
        .lk-card{width:min(400px,100%);padding:34px 30px 28px;border:1px solid var(--ui-line);border-radius:18px;background:var(--ui-surface);box-shadow:var(--ui-shadow-card);text-align:center}
        .lk-icon{display:grid;place-items:center;width:56px;height:56px;margin:0 auto 18px;border-radius:16px;border:1px solid var(--ui-line);background:color-mix(in srgb,var(--ui-accent) 12%,transparent);color:var(--ui-accent)}
        .lk-card h1{margin:0 0 8px;font-size:24px;font-weight:700}
        .lk-text{margin:0 0 20px;font-size:14px;line-height:1.6;color:var(--ui-muted)}
        .lk-user{display:flex;align-items:center;gap:12px;margin:0 0 22px;padding:12px 14px;border:1px solid var(--ui-line);border-radius:12px;background:var(--ui-surface-soft);text-align:left}
        .lk-avatar{display:grid;place-items:center;flex-shrink:0;width:40px;height:40px;border-radius:12px;border:1px solid var(--ui-line);background:color-mix(in srgb,var(--ui-accent) 14%,transparent);color:var(--ui-accent);font-weight:700}
        .lk-user strong{display:block;font-size:15px;overflow-wrap:anywhere}
        .lk-user span{display:block;margin-top:2px;font-size:12px;color:var(--ui-muted)}
        .lk-card form{margin:0}
        .lk-card form + form{margin-top:10px}
        .lk-btn{width:100%;padding:13px;border-radius:10px;font:600 15px/1.2 inherit;cursor:pointer;transition:background .16s,border-color .16s,transform .16s}
        .lk-btn:active{transform:translateY(1px)}
        .lk-primary{border:1px solid var(--ui-primary-line);background:var(--ui-primary);color:var(--ui-on-primary);box-shadow:0 1px 0 rgb(255 255 255/12%) inset,0 2px 8px rgb(15 118 110/28%)}
        .lk-primary:hover{background:var(--ui-primary-hover);border-color:var(--ui-accent)}
        .lk-danger{border:1px solid var(--ui-danger-line);background:var(--ui-danger-bg);color:var(--ui-danger)}
        .lk-danger:hover{background:var(--ui-danger-hover)}
        .lk-btn:focus-visible{outline:2px solid var(--ui-accent);outline-offset:3px}
        @media(prefers-reduced-motion:reduce){.lk-btn{transition:none}}
    </style>
</head>
<body class="billing-login">
<main class="lk-card">
    <div class="lk-icon" aria-hidden="true">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
    </div>
    <h1>Sesi dikunci</h1>
    <p class="lk-text">Tidak ada aktivitas selama 30 menit, jadi sesi dikunci untuk menjaga keamanan data.</p>

    <div class="lk-user">
        <span class="lk-avatar" aria-hidden="true" style="margin:0">{{ $initial }}</span>
        <div>
            <strong>{{ $displayName }}</strong>
            <span>Lanjutkan sebagai pengguna ini</span>
        </div>
    </div>

    <form method="POST" action="{{ route('lock.unlock') }}">
        @csrf
        <button type="submit" class="lk-btn lk-primary" autofocus>Masuk kembali</button>
    </form>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="lk-btn lk-danger">Keluar</button>
    </form>
</main>
<script src="{{ asset('js/billing-theme.js') }}?v={{ $jsVersion }}" defer></script>
</body>
</html>
