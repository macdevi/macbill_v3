@php
    $screen = \App\Services\LoginScreen::forLogin();
    $businessName = $screen['name'];
    $cssPath = public_path('css/billing-theme.css');
    $cssVersion = is_file($cssPath) ? filemtime($cssPath) : 1;
@endphp
<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    @include('partials.favicon')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Portal Pelanggan') | {{ $businessName }}</title>
    <link rel="stylesheet" href="{{ asset('css/billing-theme.css') }}?v={{ $cssVersion }}">
    <style>
        *{box-sizing:border-box}
        html{color-scheme:light}
        body.portal{margin:0;height:100vh;height:100dvh;display:flex;flex-direction:column;overflow:hidden;font-family:"Segoe UI",system-ui,-apple-system,sans-serif;background:var(--ui-bg);color:var(--ui-text)}
        .pt-bar{flex:none;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 20px;border-bottom:1px solid var(--ui-line);background:var(--ui-surface)}
        .pt-bar strong{font-size:17px}
        .pt-bar form{margin:0}
        .pt-link{padding:8px 14px;border:1px solid var(--ui-line-strong);border-radius:10px;background:none;color:var(--ui-text);font:600 13px inherit;cursor:pointer}
        .pt-wrap{width:100%;max-width:760px;flex:1;min-height:0;margin:0 auto;padding:24px 16px;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch}
        .pt-card{margin:0 0 16px;padding:20px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
        .pt-card h2{margin:0 0 4px;font-size:20px}
        .pt-muted{color:var(--ui-muted);font-size:14px}
        .pt-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin:0 0 16px}
        .pt-stat{padding:16px;border:1px solid var(--ui-line);border-radius:14px;background:var(--ui-surface)}
        .pt-stat span{display:block;font-size:13px;color:var(--ui-muted)}
        .pt-stat strong{display:block;margin-top:6px;font-size:22px}
        .pt-alert{margin:0 0 14px;padding:10px 12px;border:1px solid var(--ui-line);border-left-width:4px;border-radius:10px;font-size:14px}
        .pt-alert.err{border-color:var(--ui-danger-line);background:var(--ui-danger-bg);color:var(--ui-danger)}
        .pt-tabs{flex:none;border-top:1px solid var(--ui-line);background:var(--ui-surface);padding-bottom:env(safe-area-inset-bottom);box-shadow:0 -4px 16px rgba(36,26,58,.08)}
        .pt-tabs div{display:flex;max-width:760px;margin:0 auto}
        .pt-tabs a{flex:1;padding:9px 0 8px;text-align:center;color:var(--ui-muted);font-size:11px;font-weight:600;text-decoration:none}
        .pt-tabs a i{display:block;margin-bottom:2px;font-size:21px;font-style:normal;transition:transform .15s}
        .pt-tabs a.on{color:#7c3aed}
        .pt-tabs a.on i{transform:scale(1.2)}
        .pt-tabs a i svg{display:block;width:24px;height:24px;margin:0 auto;stroke:var(--c);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;fill:var(--c);fill-opacity:.15}
        .pt-tabs .c1{--c:#7c3aed}.pt-tabs .c2{--c:#f59e0b}.pt-tabs .c3{--c:#3b82f6}.pt-tabs .c4{--c:#16a34a}.pt-tabs .c5{--c:#ec4899}
        .pt-btn{display:inline-block;padding:11px 18px;border:1px solid var(--ui-primary-line);border-radius:10px;background:var(--ui-primary);color:var(--ui-on-primary);font:600 15px inherit;text-decoration:none;cursor:pointer}
        .pt-table{width:100%;border-collapse:collapse;font-size:14px}
        .pt-table th,.pt-table td{padding:10px 8px;border-bottom:1px solid var(--ui-line);text-align:left;vertical-align:top}
        .pt-field{width:100%;padding:12px 14px;border:1px solid var(--ui-line-strong);border-radius:10px;background:var(--ui-input);color:var(--ui-text);font-size:15px}
        .pt-label{display:block;margin:14px 0 6px;font-size:13px;font-weight:600}
        .pt-radio{display:flex;gap:10px;align-items:flex-start;margin:8px 0;padding:10px 12px;border:1px solid var(--ui-line);border-radius:10px;font-size:14px}
        .pt-pre{white-space:pre-wrap;word-break:break-word;margin:0;font:14px/1.5 ui-monospace,Menlo,Consolas,monospace}
    </style>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#ffffff">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Portal">
    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            });
        }
    </script>
    @stack('head')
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
    @if ($errors->any())
        <div class="pt-alert err" role="alert">
            @foreach ($errors->all() as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    @endif
    @yield('content')
</main>
@if (session('portal_customer_id'))
    <nav class="pt-tabs" aria-label="Menu portal">
        <div>
            <a href="{{ route('portal.home') }}" @class(['on' => request()->routeIs('portal.home')])><i class="c1"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-8 9 8v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg></i>Beranda</a>
            <a href="{{ route('portal.invoices') }}" @class(['on' => request()->routeIs('portal.invoices', 'portal.history', 'portal.receipts.*')])><i class="c2"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6" fill="none"/></svg></i>Tagihan</a>
            <a href="{{ route('portal.packages') }}" @class(['on' => request()->routeIs('portal.packages', 'portal.packages.*')])><i class="c3"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5" fill="none"/></svg></i>Paket</a>
            <a href="{{ route('portal.pay') }}" @class(['on' => request()->routeIs('portal.pay', 'portal.payments.*')])><i class="c4"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4" fill="none"/></svg></i>Bayar</a>
            <a href="{{ route('portal.help') }}" @class(['on' => request()->routeIs('portal.help')])><i class="c5"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg></i>Bantuan</a>
        </div>
    </nav>
@endif
</body>
</html>
