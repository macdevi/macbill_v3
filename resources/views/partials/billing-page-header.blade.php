<header class="topbar billing-page-header billing-network-header">
    <div class="billing-network-packets" aria-hidden="true">
        <span class="network-packet network-packet-one"></span>
        <span class="network-packet network-packet-two"></span>
        <span class="network-packet network-packet-three"></span>
        <span class="network-packet network-packet-four"></span>
    </div>

    <div class="billing-header-inner">
        <div class="billing-header-start">
            <button type="button" class="billing-header-menu"
                data-launcher-open
                title="Menu"
                aria-label="Buka menu"
                aria-haspopup="dialog"
                aria-controls="billing-launcher"
                aria-expanded="false">
                <svg width="22" height="22" viewBox="0 0 24 24"
                    fill="none" stroke="currentColor" stroke-width="1.8"
                    stroke-linecap="round" aria-hidden="true">
                    <path d="M4 6h16 M4 12h16 M4 18h16"/>
                </svg>
            </button>
        </div>

        @if(request()->routeIs('dashboard'))
            <div class="billing-header-brand">
                <span class="billing-header-brand-name">{{ \App\Models\BillingSetting::current()->business_name }}</span>
                <span class="billing-header-brand-sub">{{ $headerTitle ?? 'Dashboard' }}</span>
            </div>
        @endif

        <div class="billing-header-end">
            @can('manage-system')
                @if(request()->routeIs('packages.*'))
                    <a class="billing-header-shortcut" href="{{ route('routers.index') }}">
                        <svg width="17" height="17" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <rect x="3" y="11" width="18" height="9" rx="3"/>
                            <path d="M7 11V4M17 11V4M7 16h1M11 16h1M17 16h1"/>
                        </svg>
                        <span>Router MikroTik</span>
                    </a>
                @elseif(request()->routeIs('routers.*'))
                    <a class="billing-header-shortcut" href="{{ route('packages.index') }}">
                        <svg width="17" height="17" viewBox="0 0 24 24"
                            fill="none" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true">
                            <rect x="4" y="4" width="16" height="16" rx="4"/>
                            <path d="M8 9h8M8 13h5M8 17h3"/>
                        </svg>
                        <span>Paket Internet</span>
                    </a>
                @endif
            @endcan

            @can('access-billing')
                <div class="billing-notif" id="billing-notif" data-url="{{ route('notifications.summary') }}">
                    <button type="button" class="billing-notif-button" id="billing-notif-button"
                        title="Notifikasi" aria-label="Notifikasi"
                        aria-haspopup="dialog" aria-expanded="false"
                        aria-controls="billing-notif-panel">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="1.8"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M6 9a6 6 0 0 1 12 0c0 6 2 7.5 2 7.5H4S6 15 6 9Z"/>
                            <path d="M10 20a2 2 0 0 0 4 0"/>
                        </svg>
                        <span class="billing-notif-badge" id="billing-notif-badge" hidden>0</span>
                    </button>
                    <div class="billing-notif-panel" id="billing-notif-panel"
                        role="dialog" aria-label="Notifikasi" hidden>
                        <div class="billing-notif-head">
                            <strong>Permintaan menunggu</strong>
                            <button type="button" id="billing-notif-close" aria-label="Tutup">&times;</button>
                        </div>
                        <ul class="billing-notif-list" id="billing-notif-list"></ul>
                        <p class="billing-notif-empty" id="billing-notif-empty" hidden>Tidak ada permintaan baru.</p>
                        <a class="billing-notif-all" href="{{ route('requests.index') }}">Lihat semua permintaan</a>
                    </div>
                </div>
                <link rel="stylesheet" href="{{ asset('css/billing-notifications.css') }}?v=2">
                <script src="{{ asset('js/billing-notifications.js') }}?v=2" defer></script>
            @endcan

            @if(request()->routeIs('dashboard'))
                <div class="billing-header-meta">
                    <span class="billing-header-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr((string) auth()->user()?->name, 0, 1)) }}</span>
                    <span class="billing-header-meta-text">
                        <strong>{{ auth()->user()?->name }}</strong>
                        <small>{{ \App\Services\InvoicePeriod::today()->locale('id')->translatedFormat('l, j F Y') }}</small>
                    </span>
                </div>
            @endif

            <div class="account billing-header-account"
                aria-label="Pilihan tampilan"></div>
        </div>
    </div>
</header>
