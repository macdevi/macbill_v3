<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.favicon')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Permintaan Pelanggan | Tagihan dan Management Jaringan</title>
    <link id="billing-theme-css" rel="stylesheet" href="{{ asset('css/billing-theme.css') }}?v=1795252022983102024">
    <script src="{{ asset('js/billing-theme.js') }}?v=1795252022983102024"></script>
    <link rel="stylesheet" href="{{ asset('css/billing-page-header.css') }}?v=1795252767952418476">
    <link rel="stylesheet" href="{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/billing-network-header.css') }}?v=1795253999346304957">
    <link rel="stylesheet" href="{{ asset('css/billing-requests.css') }}?v=1">
</head>
<body>
@include('partials.billing-page-header', ['headerTitle' => 'Permintaan'])

@php
    $tabs = [
        'pending' => 'Menunggu ('.$counts['pending'].')',
        'approved' => 'Terjadwal ('.$counts['approved'].')',
        'closed' => 'Selesai',
        'all' => 'Semua',
    ];
    $tones = ['pending' => 'warn', 'approved' => 'info', 'done' => 'ok', 'rejected' => 'bad', 'cancelled' => ''];
    $tomorrow = $today->addDay()->toDateString();
@endphp

<main class="rq-page">
    <div class="rq-heading">
        <h1>Permintaan Pelanggan</h1>
        <p>Setujui perubahan paket dan tanggapi keluhan atau masalah tagihan dari portal pelanggan.</p>
    </div>

    @if(session('status'))
        <div class="rq-notice" role="status">{{ session('status') }}</div>
    @endif

    @if($errors->any())
        <div class="rq-error" role="alert">
            @foreach($errors->all() as $message)
                <div>{{ $message }}</div>
            @endforeach
        </div>
    @endif

    <nav class="rq-tabs" aria-label="Filter status">
        @foreach($tabs as $key => $label)
            <a href="{{ route('requests.index', array_filter(['status' => $key, 'type' => $type])) }}" @class(['on' => $status === $key])>{{ $label }}</a>
        @endforeach
    </nav>

    @forelse($items as $item)
        @php
            $customer = $item->customer;
            $wa = \App\Services\WhatsAppMessage::phone((string) $customer->whatsapp);
            $from = $item->currentPackage;
            $to = $item->requestedPackage;
            $diff = (int) ($to?->monthly_price ?? 0) - (int) ($from?->monthly_price ?? 0);
            $nextDate = \App\Services\CustomerPackageChange::nextEffectiveDate($customer);
            $plan = in_array($item->status, ['pending', 'approved'], true) && $item->type === 'package_change' && $to
                ? \App\Services\CustomerPackageChange::networkPlan($customer, $to)
                : null;
            $openAction = $item->status === 'approved'
                ? \App\Models\CustomerNetworkAction::where('customer_id', $customer->id)->where('kind', 'package_change')->whereNotNull('open_customer_id')->first()
                : null;
            $dueNow = $item->status === 'approved' && $item->effective_from !== null && $item->effective_from->lte($today);
        @endphp
        <article class="rq-card">
            <div class="rq-top">
                <span class="rq-type">{{ $item->typeLabel() }}</span>
                <span class="rq-badge {{ $tones[$item->status] ?? '' }}">{{ $item->statusLabel() }}</span>
            </div>
            <h2>{{ $customer->name }} <small>{{ $customer->code }}</small></h2>
            <p class="rq-meta">
                {{ $customer->router?->name ?? '-' }}
                @if($customer->wilayah) &middot; {{ $customer->wilayah->name }} @endif
                &middot; {{ $item->created_at?->locale('id')->diffForHumans() }}
                @if($wa) &middot; <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">WhatsApp</a> @endif
            </p>

            @if($item->type === 'package_change')
                <div class="rq-change">
                    <b>{{ $from?->name ?? '-' }}</b>
                    <span>&rarr;</span>
                    <b>{{ $to?->name ?? '-' }}</b>
                    <span>
                        Rp {{ number_format((int) ($from?->monthly_price ?? 0), 0, ',', '.') }}
                        &rarr; Rp {{ number_format((int) ($to?->monthly_price ?? 0), 0, ',', '.') }}
                        <span class="rq-diff {{ $diff > 0 ? 'up' : ($diff < 0 ? 'down' : '') }}">
                            ({{ $diff > 0 ? '+' : ($diff < 0 ? '-' : '') }}Rp {{ number_format(abs($diff), 0, ',', '.') }})
                        </span>
                    </span>
                </div>
                @if($plan)
                    <p class="rq-note">
                        @if($plan['error'])
                            <span class="rq-warn">{{ $plan['error'] }}</span>
                        @elseif($plan['switch'])
                            Router: profil <code>{{ $plan['from'] }}</code> &rarr; <code>{{ $plan['to'] }}</code>.
                            Sesi PPPoE aktif diputus singkat saat diterapkan (pukul 00:30 WIB).
                        @elseif($customer->service_type === 'pppoe')
                            Router: profil normal sama, tidak ada perubahan di router.
                        @else
                            IP statis: tidak ada perubahan di router.
                        @endif
                    </p>
                @endif
                @if($openAction)
                    <p class="rq-note rq-warn">
                        Tindakan router {{ $openAction->status === 'uncertain' ? 'belum pasti; sistem memverifikasi otomatis' : 'sedang berjalan' }}.
                    </p>
                @endif
            @else
                <p class="rq-message">{{ $item->message }}</p>
            @endif

            @if($item->status === 'approved')
                <p class="rq-note">
                    Berlaku mulai <strong>{{ $item->effective_from?->locale('id')->translatedFormat('j F Y') }}</strong>
                    (diterapkan otomatis pukul 00:30 WIB, setelah tagihan terbit).
                    @if($dueNow) Jadwal sudah lewat tetapi belum diterapkan. Periksa paket tujuan dan status pelanggan. @endif
                </p>
            @endif

            @if($item->admin_note)
                <p class="rq-note">Catatan admin: {{ $item->admin_note }}</p>
            @endif

            @if($item->status === 'pending' && $item->type === 'package_change')
                <div class="rq-actions">
                    <form method="POST" action="{{ route('requests.approve', $item->id) }}">
                        @csrf
                        <label class="rq-label" for="eff-{{ $item->id }}">Paket baru berlaku mulai</label>
                        <input class="rq-field" id="eff-{{ $item->id }}" type="date" name="effective_from"
                            min="{{ $tomorrow }}" value="{{ $nextDate?->toDateString() }}" required>
                        <input class="rq-field" name="admin_note" maxlength="500" placeholder="Catatan (opsional)">
                        <button type="submit" class="rq-btn primary">Setujui</button>
                        <span class="rq-note">Pada tanggal berlaku, billing dan profil PPPoE di router diganti bersamaan (lihat rencana di atas).</span>
                    </form>
                    <form method="POST" action="{{ route('requests.reject', $item->id) }}">
                        @csrf
                        <label class="rq-label" for="rej-{{ $item->id }}">Alasan penolakan</label>
                        <input class="rq-field" id="rej-{{ $item->id }}" name="admin_note" maxlength="500" placeholder="Terlihat oleh pelanggan">
                        <button type="submit" class="rq-btn danger">Tolak</button>
                    </form>

                    <form method="POST" action="{{ route('requests.preview', $item->id) }}">
                        @csrf
                        <button type="submit" class="rq-btn">Periksa router (baca saja)</button>
                    </form>
                </div>
            @elseif($item->status === 'pending')
                <div class="rq-actions">
                    <form method="POST" action="{{ route('requests.complete', $item->id) }}">
                        @csrf
                        <label class="rq-label" for="done-{{ $item->id }}">Balasan untuk pelanggan</label>
                        <input class="rq-field" id="done-{{ $item->id }}" name="admin_note" maxlength="500" placeholder="Opsional, terlihat di portal">
                        <button type="submit" class="rq-btn primary">Tandai selesai</button>
                    </form>
                </div>
            @elseif($item->status === 'approved')
                <div class="rq-actions">
                    <form method="POST" action="{{ route('requests.unschedule', $item->id) }}">
                        @csrf
                        <button type="submit" class="rq-btn danger">Batalkan jadwal</button>
                    </form>

                    <form method="POST" action="{{ route('requests.preview', $item->id) }}">
                        @csrf
                        <button type="submit" class="rq-btn">Periksa router (baca saja)</button>
                    </form>
                </div>
            @endif
        </article>
    @empty
        <div class="rq-card rq-empty">Tidak ada permintaan pada filter ini.</div>
    @endforelse

    @if($items->hasPages())
        <div class="rq-pager">{{ $items->links() }}</div>
    @endif
</main>

@include('partials.billing-launcher')
<script src="{{ asset('js/billing-launcher.js') }}?v=1795253508806308910" defer></script>
</body>
</html>
