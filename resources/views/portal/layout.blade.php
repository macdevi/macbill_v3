@php
    $screen = \App\Services\LoginScreen::forLogin();
    $businessName = $screen['name'];
    $cssPath = public_path('css/billing-theme.css');
    $cssVersion = is_file($cssPath) ? filemtime($cssPath) : 1;
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Portal Pelanggan') | {{ $businessName }}</title>
    <script>
        try {
            var t = localStorage.getItem('billing-theme');
            document.documentElement.dataset.theme = (t === 'light' || t === 'dark') ? t : 'dark';
        } catch (e) {}
    </script>
    <link rel="stylesheet" href="{{ asset('css/billing-theme.css') }}?v={{ $cssVersion }}">
    <style>
        *{box-sizing:border-box}
        body.portal{margin:0;min-height:100vh;font-family:"Segoe UI",system-ui,-apple-system,sans-serif;background:var(--ui-bg);color:var(--ui-text)}
        .pt-bar{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;border-bottom:1px solid var(--ui-line);background:var(--ui-surface)}
        .pt-bar strong{font-size:17px}
        .pt-bar form{margin:0}
        .pt-link{padding:8px 14px;border:1px solid var(--ui-line-strong);border-radius:10px;background:none;color:var(--ui-text);font:600 13px inherit;cursor:pointer}
        .pt-wrap{max-width:760px;margin:0 auto;padding:24px 16px 48px}
        .pt-card{margin:0 0 16px;padding:20px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
        .pt-card h2{margin:0 0 4px;font-size:20px}
        .pt-muted{color:var(--ui-muted);font-size:14px}
        .pt-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:0 0 16px}
        .pt-stat{padding:16px;border:1px solid var(--ui-line);border-radius:14px;background:var(--ui-surface)}
        .pt-stat span{display:block;font-size:13px;color:var(--ui-muted)}
        .pt-stat strong{display:block;margin-top:6px;font-size:22px}
        .pt-alert{margin:0 0 14px;padding:10px 12px;border:1px solid var(--ui-line);border-left-width:4px;border-radius:10px;font-size:14px}
    </style>
</head>
<body class="portal">
<header class="pt-bar">
    <strong>{{ $businessName }}</strong>
    @if (session('portal_customer_id'))
        <form method="POST" action="{{ route('portal.logout') }}">
            @csrf
            <button type="submit" class="pt-link">Keluar</button>
        </form>
    @endif
</header>
<main class="pt-wrap">
    @if (session('status'))
        <div class="pt-alert" role="status">{{ session('status') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
