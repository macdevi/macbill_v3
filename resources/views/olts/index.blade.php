@php
    $statusResult = session('olt_status');
    $dialogOpen = in_array(old('_dialog'), ['olt-edit', 'olt-create'], true) ? old('_dialog') : null;
@endphp
<!DOCTYPE html>
<html lang='id'>
<head>
    @include('partials.favicon')
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <meta name='csrf-token' content='{{ csrf_token() }}'>
    <title>OLT | Tagihan dan Management Jaringan</title>
    <link rel='stylesheet' href='{{ asset('css/billing-routers.css') }}?v=1795252022983102024'>
    <link id='billing-theme-css' rel='stylesheet' href='{{ asset('css/billing-theme.css') }}?v=1795252022983102024'>
    <script src='{{ asset('js/billing-theme.js') }}?v=1795252022983102024'></script>
    <link rel='stylesheet' href='{{ asset('css/billing-page-header.css') }}?v=1795252767952418476'>
    <link rel='stylesheet' href='{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}'>
    <link rel='stylesheet' href='{{ asset('css/billing-network-header.css') }}?v=1795253999346304957'>
    <style>
        .olt-tabs { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin: 0 0 16px; }
        .olt-tab { padding: 8px 14px; border: 1px solid rgba(128, 128, 128, 0.35); border-radius: 999px; text-decoration: none; color: inherit; }
        .olt-tab small { opacity: 0.65; margin-left: 6px; }
        .olt-tab.is-active { background: rgba(37, 99, 235, 0.14); border-color: rgba(37, 99, 235, 0.55); font-weight: 600; }
        .olt-gear { font-size: 18px; line-height: 1; }
        .olt-dialog { width: min(560px, calc(100vw - 24px)); max-height: calc(100vh - 24px); padding: 0; border: 0; border-radius: 12px; background: Canvas; color: CanvasText; }
        .olt-dialog::backdrop { background: rgba(0, 0, 0, 0.5); }
        .olt-dialog-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .olt-dialog-actions form { margin: 0; }
        .onu-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin: 12px 0; }
        .onu-card { border: 1px solid rgba(128, 128, 128, 0.25); border-left: 4px solid var(--onu-accent, rgba(128, 128, 128, 0.45)); border-radius: 12px; padding: 12px 14px; }
        .onu-card.is-ok { --onu-accent: #16a34a; }
        .onu-card.is-warn { --onu-accent: #eab308; }
        .onu-card.is-bad { --onu-accent: #dc2626; }
        a.onu-card { display: block; color: inherit; text-decoration: none; cursor: pointer; transition: background 0.15s; }
        a.onu-card:hover { background: rgba(128, 128, 128, 0.08); }
        a.onu-card.is-active { background: rgba(37, 99, 235, 0.10); box-shadow: 0 0 0 2px var(--onu-accent, #2563eb); }
        .onu-search { margin: 12px 0; }
        .onu-search label { display: block; font-size: 12px; opacity: 0.75; margin-bottom: 4px; }
        .onu-search input { width: 100%; max-width: 360px; }
        .onu-card span { display: block; font-size: 12px; opacity: 0.75; }
        .onu-card strong { display: block; margin-top: 2px; font-size: 26px; line-height: 1.2; font-variant-numeric: tabular-nums; }
        .onu-text-ok { color: #1f9d55; }
        .onu-text-bad { color: #d6293e; }
        .onu-text-warn { color: #b97800; }
        .onu-pons { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0 12px; }
        .onu-pons a { padding: 4px 12px; border: 1px solid rgba(128, 128, 128, 0.35); border-radius: 8px; text-decoration: none; color: inherit; font-size: 13px; }
        .onu-pons a.is-active { background: rgba(37, 99, 235, 0.14); border-color: rgba(37, 99, 235, 0.55); font-weight: 600; }
        .onu-table-wrap { overflow-x: auto; }
        .onu-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .onu-table th, .onu-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
        .onu-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .onu-online, .onu-rx-ok { background: rgba(34, 160, 90, 0.16); color: #1f9d55; }
        .onu-offline, .onu-rx-bad { background: rgba(220, 53, 69, 0.16); color: #d6293e; }
        .onu-rx-warn { background: rgba(240, 160, 20, 0.18); color: #b97800; }
        .onu-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; margin: 12px 0; }
        .onu-filter input, .onu-filter select { width: auto; min-width: 140px; }
        #onu-sync-status.is-error { color: #d6293e; }
    </style>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'OLT'])

    <main class='router-page'>
        <div class='router-page-heading'>
            <h1>OLT</h1>
            <p>Pilih OLT pada tab. Daftar ONU HSGQ diperbarui otomatis tiap 1 menit selama halaman ini terbuka. Pengaturan koneksi ada di ikon gear.</p>
        </div>

        @if (session('status'))
            <div class='router-notice' role='status'>{{ session('status') }}</div>
        @endif

        <nav class='olt-tabs' aria-label='Daftar OLT'>
            @foreach ($olts as $item)
                @php($isActive = $active && (int) $item->id === (int) $active->id)
                <a class='olt-tab {{ $isActive ? 'is-active' : '' }}' href='{{ route('olts.index', ['olt' => $item->id]) }}' @if ($isActive) aria-current='page' @endif>
                    {{ $item->name }}<small>{{ \App\Models\Olt::VENDORS[$item->vendor] ?? $item->vendor }}</small>
                </a>
            @endforeach
            <button type='button' class='rm-button' data-open='olt-create'>+ OLT</button>
        </nav>

        @if ($active)
            <section class='router-card'>
                <div class='router-card-heading'>
                    <div>
                        <h2>{{ $active->name }}</h2>
                        <p class='router-address'>{{ $active->host }} &middot; UDP {{ $active->snmp_port }}</p>
                    </div>
                    <div class='router-item-actions'>
                        @if ($onu)
                            <button type='button' class='rm-button' id='onu-sync-now'>Sinkron sekarang</button>
                        @endif
                        <button type='button' class='rm-button olt-gear' data-open='olt-edit' aria-label='Pengaturan OLT' title='Pengaturan OLT'>&#9881;</button>
                    </div>
                </div>

                <div class='router-tags'>
                    <span>{{ \App\Models\Olt::VENDORS[$active->vendor] ?? $active->vendor }}</span>
                    <span>SNMP v{{ $active->snmp_version }}</span>
                    @if ($active->pon_ports)
                        <span>{{ $active->pon_ports }} PON</span>
                    @endif
                    @if ($active->wilayah)
                        <span>{{ $active->wilayah->name }}</span>
                    @endif
                </div>

                @if ($statusResult && (int) $statusResult['olt_id'] === (int) $active->id)
                    <div class='router-test-result {{ $statusResult['ok'] ? 'is-success' : 'is-failed' }}' role='status'>
                        <div class='router-test-result-heading'>
                            <strong>{{ $statusResult['ok'] ? 'Koneksi terbaca' : 'Koneksi belum berhasil' }}</strong>
                            <time datetime='{{ $statusResult['checked_at'] }}'>
                                {{ \Illuminate\Support\Carbon::parse($statusResult['checked_at'])->format('d/m/Y H:i:s T') }}
                            </time>
                        </div>

                        @if ($statusResult['ok'])
                            @php($ports = collect($statusResult['interfaces']))
                            <dl class='router-test-data'>
                                <div><dt>Nama</dt><dd>{{ $statusResult['name'] }}</dd></div>
                                <div><dt>Uptime</dt><dd>{{ $statusResult['uptime'] }}</dd></div>
                                <div><dt>Port aktif</dt><dd>{{ $ports->where('up', true)->count() }} dari {{ $ports->count() }}</dd></div>
                            </dl>
                            <p>{{ $statusResult['description'] }}</p>
                        @else
                            <p>{{ $statusResult['message'] }}</p>
                        @endif
                    </div>
                @endif

                @if ($onu)
                    <p id='onu-sync-status' class='router-test-hint' aria-live='polite'>Hanya membaca data lewat SNMP.</p>

                    <div class='onu-search'>
                        <label for='onu-q'>Cari nama atau MAC</label>
                        <input id='onu-q' type='search' value='{{ $onu['filters']['q'] }}' placeholder='Ketik nama atau MAC' autocomplete='off' autocapitalize='none' spellcheck='false'>
                    </div>

                    <div id='onu-live'
                        data-sync-url='{{ route('olts.onus.sync', $active) }}'
                        data-table-url='{{ route('olts.onus.table', $active) }}'>
                        @include('olts._onu-live', $onu)
                    </div>
                @else
                    <div class='router-empty'>
                        <h3>Daftar ONU belum tersedia</h3>
                        <p>Pembacaan ONU baru tersedia untuk OLT HSGQ. Pengaturan koneksi tetap bisa diubah lewat ikon gear.</p>
                    </div>
                @endif
            </section>

            <dialog id='olt-edit' class='olt-dialog' aria-labelledby='olt-edit-title'>
                <div class='router-card'>
                    <div class='router-card-heading'>
                        <h2 id='olt-edit-title'>Pengaturan {{ $active->name }}</h2>
                        <button type='button' class='rm-button' data-close>Tutup</button>
                    </div>

                    @include('olts._form', ['dialogId' => 'olt-edit', 'olt' => $active, 'areas' => $areas])

                    <div class='olt-dialog-actions'>
                        <form method='POST' action='{{ route('olts.status', $active) }}'>
                            @csrf
                            <button type='submit' class='rm-button'>Uji koneksi</button>
                        </form>
                        <form method='POST' action='{{ route('olts.destroy', $active) }}' data-confirm='Hapus data OLT ini dari aplikasi?'>
                            @csrf
                            @method('DELETE')
                            <button type='submit' class='rm-button rm-danger'>Hapus OLT</button>
                        </form>
                    </div>
                </div>
            </dialog>
        @else
            <div class='router-empty'>
                <h3>Belum ada OLT</h3>
                <p>Tekan tombol + OLT untuk menambahkan OLT pertama.</p>
            </div>
        @endif

        <dialog id='olt-create' class='olt-dialog' aria-labelledby='olt-create-title'>
            <div class='router-card'>
                <div class='router-card-heading'>
                    <h2 id='olt-create-title'>Tambah OLT</h2>
                    <button type='button' class='rm-button' data-close>Tutup</button>
                </div>

                @include('olts._form', ['dialogId' => 'olt-create', 'olt' => null, 'areas' => $areas])
            </div>
        </dialog>
    </main>

    @include('partials.billing-launcher')
    <script src='{{ asset('js/billing-launcher.js') }}?v=1795253508806308910' defer></script>
    <script>
        (() => {
            document.querySelectorAll('[data-open]').forEach((button) => {
                button.addEventListener('click', () => document.getElementById(button.dataset.open)?.showModal());
            });
            document.querySelectorAll('[data-close]').forEach((button) => {
                button.addEventListener('click', () => button.closest('dialog')?.close());
            });
            document.querySelectorAll('form[data-confirm]').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    if (!window.confirm(form.dataset.confirm)) {
                        event.preventDefault();
                    }
                });
            });

            const reopen = @json($dialogOpen);
            if (reopen) {
                document.getElementById(reopen)?.showModal();
            }

            const live = document.getElementById('onu-live');
            if (!live) {
                return;
            }

            const INTERVAL_MS = 60000;
            const statusEl = document.getElementById('onu-sync-status');
            const syncButton = document.getElementById('onu-sync-now');
            const token = document.querySelector('meta[name="csrf-token"]').content;
            let timer = null;
            let running = false;

            const setStatus = (text, isError) => {
                statusEl.textContent = text;
                statusEl.classList.toggle('is-error', Boolean(isError));
            };

            async function refresh(force) {
                if (running || document.hidden) {
                    return;
                }
                running = true;
                if (syncButton) {
                    syncButton.disabled = true;
                }
                setStatus('Menyinkronkan...', false);

                try {
                    const response = await fetch(live.dataset.syncUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({ force: Boolean(force) }),
                    });
                    const data = await response.json().catch(() => ({}));

                    if (response.status === 429) {
                        setStatus('Terlalu sering meminta sinkron. Coba lagi sebentar lagi.', true);
                    } else if (!response.ok || data.ok === false) {
                        setStatus(data.message || 'Sinkron gagal. Data sebelumnya tetap ditampilkan.', true);
                    } else {
                        setStatus(data.skipped ? 'Data sudah terbaru.' : data.message, false);
                    }

                    const table = await fetch(live.dataset.tableUrl + window.location.search, {
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (table.ok) {
                        live.innerHTML = await table.text();
                    }
                } catch (error) {
                    setStatus('Koneksi ke aplikasi terputus. Mencoba lagi pada siklus berikutnya.', true);
                } finally {
                    running = false;
                    if (syncButton) {
                        syncButton.disabled = false;
                    }
                }
            }

            let tableSeq = 0;
            async function loadTable() {
                const seq = ++tableSeq;
                try {
                    const response = await fetch(live.dataset.tableUrl + window.location.search, {
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    if (response.ok && seq === tableSeq) {
                        live.innerHTML = await response.text();
                    }
                } catch (error) {
                    setStatus('Gagal memuat daftar ONU.', true);
                }
            }

            live.addEventListener('click', (event) => {
                const link = event.target.closest('a[data-live]');
                if (!link || event.metaKey || event.ctrlKey || event.shiftKey) {
                    return;
                }
                event.preventDefault();
                history.replaceState(null, '', link.href);
                loadTable();
            });

            const searchInput = document.getElementById('onu-q');
            let searchTimer = null;
            if (searchInput) {
                searchInput.addEventListener('input', () => {
                    window.clearTimeout(searchTimer);
                    searchTimer = window.setTimeout(() => {
                        const url = new URL(window.location.href);
                        const term = searchInput.value.trim();
                        if (term) {
                            url.searchParams.set('q', term);
                        } else {
                            url.searchParams.delete('q');
                        }
                        history.replaceState(null, '', url);
                        loadTable();
                    }, 300);
                });
            }

            function start() {
                stop();
                timer = window.setInterval(() => refresh(false), INTERVAL_MS);
            }

            function stop() {
                if (timer !== null) {
                    window.clearInterval(timer);
                    timer = null;
                }
            }

            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    stop();
                } else {
                    refresh(false);
                    start();
                }
            });

            if (syncButton) {
                syncButton.addEventListener('click', () => refresh(true));
            }

            if (!document.hidden) {
                refresh(false);
                start();
            }
        })();
    </script>
</body>
</html>
