<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.favicon')
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1425">
    <link rel="manifest" href="/manifest.webmanifest">
    @auth<script src="/js/idle-lock.js?v=1" defer></script>@endauth
    <title>Riwayat Pasang Baru | Tagihan dan Management Jaringan</title>
    @foreach(['billing-theme','billing-page-header','billing-launcher','billing-network-header','billing-pasang-baru'] as $file)
        <link rel="stylesheet" href="{{ asset('css/'.$file.'.css') }}?v={{ filemtime(public_path('css/'.$file.'.css')) }}">
    @endforeach
    <script src="{{ asset('js/billing-theme.js') }}?v={{ filemtime(public_path('js/billing-theme.js')) }}"></script>
</head>
<body>
@include('partials.billing-page-header', ['headerTitle' => 'Pasang Baru'])

<main class="pb-page">
    <div class="pb-heading pb-bar">
        <div>
            <span class="pb-eyebrow">PELANGGAN BARU</span>
            <h1 class="pb-sr">Pasang Baru</h1>
            <p>Riwayat pemasangan dan pelanggan yang menunggu aktivasi.</p>
        </div>
        <button type="button" class="pb-add" id="pb-open">+ Pasang baru</button>
    </div>

    @if(session('status'))
        <div class="pb-alert pb-ok" role="status">{{ session('status') }}</div>
    @endif
    @if(session('warning'))
        <div class="pb-alert pb-warn" role="alert">{{ session('warning') }}</div>
    @endif
    @if($errors->any() && ! old('request_key'))
        <div class="pb-alert pb-error" role="alert">
            <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    @php
        $openForm = request()->boolean('baru') || filled(old('request_key'));
    @endphp
    <dialog id="pb-form-dialog" aria-labelledby="pb-form-title" @if($openForm) data-open="1" @endif>
        <div class="pb-modal-head">
            <h2 id="pb-form-title">Pasang baru</h2>
            <button type="button" class="pb-x" aria-label="Tutup" data-pb-close>&times;</button>
        </div>
        <div class="pb-modal-body">
            @if($errors->any() && old('request_key'))
                <div class="pb-alert pb-error" role="alert">
                    <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </div>
            @endif
            @include('pasang-baru._form')
        </div>
    </dialog>

    <dialog id="pb-nota"
        @if(session('nota_receipt')) data-auto="{{ route('payments.nota', session('nota_receipt')) }}" @endif>
        <h2>Nota pemasangan</h2>
        <pre id="pb-nota-text">Memuat nota...</pre>
        <div class="pb-nota-actions">
            <button type="button" id="pb-nota-copy">Salin</button>
            <a id="pb-nota-wa" href="#" target="_blank" rel="noopener" hidden>Kirim WhatsApp</a>
            <button type="button" id="pb-nota-close">Tutup</button>
        </div>
    </dialog>

    <section class="pb-card">
        <form method="GET" action="{{ route('pasang-baru.index') }}" class="pb-search">
            <input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Cari nama atau username">
            <button type="submit">Cari</button>
            @if($q !== '')
                <a href="{{ route('pasang-baru.index') }}">Reset</a>
            @endif
        </form>

        @if($customers->isEmpty())
            <p class="pb-hint">
                @if($q !== '')
                    Tidak ada hasil untuk "{{ $q }}".
                @else
                    Belum ada riwayat pemasangan. Tekan "+ Pasang baru" untuk mendaftarkan pelanggan.
                @endif
            </p>
        @else
            <ul class="pb-pending pb-history">
                @foreach($customers as $c)
                    @php
                        $action = $actions->get($c->id);
                        $receipt = $receipts->get($c->id);
                        $isPending = ! $c->trashed() && $c->service_status === 'pending';
                        $username = $c->pppoe_username ?: $c->deleted_username;

                        if ($c->trashed()) {
                            $badge = ['Dihapus', 'pb-badge-muted'];
                        } elseif ($open->has($c->id)) {
                            $badge = ['Perlu diperiksa manual', 'pb-badge-warn'];
                        } elseif ($isPending) {
                            $badge = ['Menunggu aktivasi', 'pb-badge-warn'];
                        } elseif ($c->service_status === 'active') {
                            $badge = ['Aktif', 'pb-badge-ok'];
                        } else {
                            $badge = ['Dihentikan', 'pb-badge-muted'];
                        }
                    @endphp
                    <li>
                        <div>
                            <strong>{{ $c->name }}</strong>
                            <span>{{ $username ?: '-' }} &middot; {{ $c->router?->name ?? $c->router?->host ?? '-' }} &middot; {{ $c->package?->name ?? '-' }}</span>
                            <span>Terdaftar {{ $c->created_at?->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }}@if($action?->actor_name) oleh {{ $action->actor_name }}@endif</span>
                        </div>

                        <div class="pb-meta">
                            <span class="pb-badge {{ $badge[1] }}">{{ $badge[0] }}</span>
                            @if($receipt)
                                <span class="pb-fee">
                                    {{ $receipt->status === 'void' ? 'Biaya dibatalkan' : 'Biaya Rp'.number_format((int) $receipt->amount, 0, ',', '.') }}
                                </span>
                                <button type="button" data-pb-nota="{{ route('payments.nota', $receipt) }}">Nota</button>
                            @endif
                        </div>

                        @if($isPending)
                            @if($open->has($c->id))
                                <em>Perlu diperiksa manual ({{ $open[$c->id] }})</em>
                            @else
                                @if($receipt && $receipt->status === 'active')
                                    <form method="POST" action="{{ route('payments.void', $receipt) }}" data-pb-void>
                                        @csrf
                                        <input type="hidden" name="reason" value="">
                                        <input type="hidden" name="confirmed" value="1">
                                        <button type="submit">Batalkan penerimaan Rp{{ number_format((int) $receipt->amount, 0, ',', '.') }}</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('pasang-baru.activate', $c) }}"
                                    data-pb-retry data-name="{{ $c->pppoe_username }}">
                                    @csrf
                                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <button type="submit">Coba aktifkan lagi</button>
                                </form>
                                <form method="POST" action="{{ route('customers.destroy', $c) }}"
                                    data-pb-cancel data-name="{{ $c->name }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="mode" value="billing">
                                    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                    <button type="submit">Batalkan</button>
                                </form>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>

            @if($customers->hasPages())
                <nav class="pb-pager" aria-label="Halaman riwayat">
                    @if($customers->onFirstPage())
                        <span>&lsaquo; Sebelumnya</span>
                    @else
                        <a href="{{ $customers->previousPageUrl() }}">&lsaquo; Sebelumnya</a>
                    @endif
                    <span>Halaman {{ $customers->currentPage() }} dari {{ $customers->lastPage() }}</span>
                    @if($customers->hasMorePages())
                        <a href="{{ $customers->nextPageUrl() }}">Berikutnya &rsaquo;</a>
                    @else
                        <span>Berikutnya &rsaquo;</span>
                    @endif
                </nav>
            @endif
        @endif
    </section>
</main>

@include('partials.billing-launcher')

<script src="{{ asset('js/billing-launcher.js') }}?v={{ filemtime(public_path('js/billing-launcher.js')) }}" defer></script>

<script>
(function () {
    var dlg = document.getElementById('pb-nota');
    var text = document.getElementById('pb-nota-text');
    var wa = document.getElementById('pb-nota-wa');

    function openNota(url) {
        text.textContent = 'Memuat nota...';
        wa.hidden = true;
        if (!dlg.open) dlg.showModal();
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('gagal'); return r.json(); })
            .then(function (d) {
                text.textContent = d.text;
                if (d.url) { wa.href = d.url; wa.hidden = false; }
            })
            .catch(function () { text.textContent = 'Nota tidak dapat dimuat. Muat ulang halaman lalu coba lagi.'; });
    }

    Array.prototype.forEach.call(document.querySelectorAll('[data-pb-nota]'), function (b) {
        b.addEventListener('click', function () { openNota(b.dataset.pbNota); });
    });

    document.getElementById('pb-nota-copy').addEventListener('click', function () {
        if (navigator.clipboard) navigator.clipboard.writeText(text.textContent);
    });
    document.getElementById('pb-nota-close').addEventListener('click', function () { dlg.close(); });

    if (dlg.dataset.auto) openNota(dlg.dataset.auto);

    Array.prototype.forEach.call(document.querySelectorAll('[data-pb-void]'), function (f) {
        f.addEventListener('submit', function (e) {
            var reason = window.prompt('Alasan pembatalan penerimaan (minimal 5 karakter):', '');
            if (!reason || reason.trim().length < 5) { e.preventDefault(); return; }
            f.querySelector('[name=reason]').value = reason.trim();
            f.querySelector('button').disabled = true;
        });
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-pb-cancel]'), function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm('Batalkan dan hapus pelanggan "' + f.dataset.name + '" dari billing? Akun router tidak diubah.')) {
                e.preventDefault();
                return;
            }
            f.querySelector('button').disabled = true;
        });
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-pb-retry]'), function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm('Buat akun PPPoE "' + f.dataset.name + '" di router sekarang?')) {
                e.preventDefault();
                return;
            }
            f.querySelector('button').disabled = true;
        });
    });
})();
</script>
@include('pasang-baru._form_script')

<script>
(function () {
    var dlg = document.getElementById('pb-form-dialog');
    var form = document.getElementById('pb-form');
    var dirty = false;
    var message = 'Tutup form? Isian yang belum disimpan akan dibuang.';

    function closeForm() {
        if (dirty && !window.confirm(message)) return;
        dlg.close();
    }

    Array.prototype.forEach.call(dlg.querySelectorAll('[data-pb-close]'), function (b) {
        b.addEventListener('click', closeForm);
    });

    dlg.addEventListener('cancel', function (e) {
        if (dirty && !window.confirm(message)) e.preventDefault();
    });

    dlg.addEventListener('close', function () {
        form.reset();
        setTimeout(function () {
            ['pb-wilayah', 'pb-price-mode'].forEach(function (id) {
                document.getElementById(id).dispatchEvent(new Event('change'));
            });
            ['pb-fee', 'pb-cost'].forEach(function (id) {
                document.getElementById(id).dispatchEvent(new Event('input'));
            });
            dirty = false;
        }, 0);
    });

    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('change', function () { dirty = true; });

    document.getElementById('pb-open').addEventListener('click', function () {
        dlg.showModal();
    });

    if (dlg.dataset.open) {
        dlg.showModal();
        dirty = form.querySelector('[name=name]').value !== '';
    }
})();
</script>

</body>
</html>
