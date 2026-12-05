<!DOCTYPE html>
<html lang='id'>
<head>
    @include('partials.favicon')
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <title>OLT | Tagihan dan Management Jaringan</title>
    <link rel='stylesheet' href='{{ asset('css/billing-routers.css') }}?v=1795252022983102024'>
    <link id='billing-theme-css' rel='stylesheet' href='{{ asset('css/billing-theme.css') }}?v=1795252022983102024'>
    <script src='{{ asset('js/billing-theme.js') }}?v=1795252022983102024'></script>
    <link rel='stylesheet' href='{{ asset('css/billing-page-header.css') }}?v=1795252767952418476'>
    <link rel='stylesheet' href='{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}'>
    <link rel='stylesheet' href='{{ asset('css/billing-network-header.css') }}?v=1795253999346304957'>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'OLT'])

    <main class='router-page'>
        <div class='router-page-heading'>
            <h1>OLT</h1>
            <p>Data OLT HSGQ, C-Data, dan Jo-Link. Cek status membaca SNMP standar. Daftar ONU dan redaman baru tersedia untuk HSGQ.</p>
        </div>

        @if (session('status'))
            <div class='router-notice' role='status'>{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class='router-error' role='alert'>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class='router-layout router-list-only'>
            <section class='router-card'>
                <div class='router-card-heading'>
                    <h2>{{ $editing ? 'Edit OLT' : 'Tambah OLT' }}</h2>
                    @if ($editing)
                        <a class='rm-button' href='{{ route('olts.index') }}'>Batal edit</a>
                    @endif
                </div>

                <form method='POST' action='{{ $editing ? route('olts.update', $editing) : route('olts.store') }}'>
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @endif

                    <label for='olt-name'>Nama OLT</label>
                    <input id='olt-name' name='name' required maxlength='100'
                        value='{{ old('name', $editing?->name) }}' placeholder='OLT Pusat'>

                    <label for='olt-vendor'>Merek</label>
                    <select id='olt-vendor' name='vendor' required>
                        @foreach (\App\Models\Olt::VENDORS as $key => $label)
                            <option value='{{ $key }}' @selected(old('vendor', $editing?->vendor) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <div class='router-form-row'>
                        <div>
                            <label for='olt-host'>IP / hostname</label>
                            <input id='olt-host' name='host' required maxlength='253'
                                value='{{ old('host', $editing?->host) }}'
                                autocapitalize='none' spellcheck='false'>
                        </div>
                        <div>
                            <label for='olt-port'>Port SNMP (UDP)</label>
                            <input id='olt-port' name='snmp_port' type='number' min='1' max='65535' required
                                value='{{ old('snmp_port', $editing?->snmp_port ?? 161) }}'>
                        </div>
                    </div>

                    <div class='router-form-row'>
                        <div>
                            <label for='olt-version'>Versi SNMP</label>
                            <select id='olt-version' name='snmp_version'>
                                <option value='2c' @selected(old('snmp_version', $editing?->snmp_version ?? '2c') === '2c')>v2c</option>
                                <option value='1' @selected(old('snmp_version', $editing?->snmp_version) === '1')>v1</option>
                            </select>
                        </div>
                        <div>
                            <label for='olt-pon'>Jumlah port PON <span>(opsional)</span></label>
                            <input id='olt-pon' name='pon_ports' type='number' min='1' max='128'
                                value='{{ old('pon_ports', $editing?->pon_ports) }}'>
                        </div>
                    </div>

                    <label for='olt-community'>Community SNMP <span>{{ $editing ? '(kosongkan jika tidak diganti)' : '' }}</span></label>
                    <input id='olt-community' name='snmp_community' type='password' maxlength='255'
                        autocomplete='new-password' @required(! $editing)>

                    <label for='olt-wilayah'>Wilayah</label>
                    <select id='olt-wilayah' name='wilayah_id'>
                        <option value=''>Tanpa wilayah</option>
                        @foreach ($areas as $area)
                            <option value='{{ $area->id }}' @selected((int) old('wilayah_id', $editing?->wilayah_id) === $area->id)>{{ $area->name }}</option>
                        @endforeach
                    </select>

                    <div class='router-modal-actions'>
                        <button class='router-save' type='submit'>Simpan OLT</button>
                    </div>
                    <p class='router-help'>Menyimpan tidak menghubungi perangkat. Community disimpan terenkripsi.</p>
                </form>
            </section>

            <section class='router-card'>
                <div class='router-card-heading'>
                    <h2>Daftar OLT</h2>
                    <span>{{ $olts->count() }} perangkat</span>
                </div>

                @php($olive = session('olt_status'))

                @forelse ($olts as $olt)
                    <article class='router-list-item'>
                        <div class='router-list-title'>
                            <h3>{{ $olt->name }}</h3>
                            <div class='router-item-actions'>
                                <a class='rm-button' href='{{ route('olts.onus', $olt) }}'>Daftar ONU</a>
                                <a class='rm-button' href='{{ route('olts.index', ['edit' => $olt->id]) }}'>Edit</a>
                                <form method='POST' action='{{ route('olts.destroy', $olt) }}'
                                    onsubmit='return confirm("Hapus data OLT ini dari aplikasi?")'>
                                    @csrf
                                    @method('DELETE')
                                    <button type='submit' class='rm-button rm-danger'>Hapus</button>
                                </form>
                            </div>
                        </div>
                        <p class='router-address'>{{ $olt->host }} &middot; UDP {{ $olt->snmp_port }}</p>
                        <div class='router-tags'>
                            <span>{{ \App\Models\Olt::VENDORS[$olt->vendor] ?? $olt->vendor }}</span>
                            <span>SNMP v{{ $olt->snmp_version }}</span>
                            @if ($olt->pon_ports)
                                <span>{{ $olt->pon_ports }} PON</span>
                            @endif
                            @if ($olt->wilayah)
                                <span>{{ $olt->wilayah->name }}</span>
                            @endif
                        </div>

                        <form class='router-test-form' method='POST' action='{{ route('olts.status', $olt) }}'>
                            @csrf
                            <button type='submit' class='router-test-button'>Cek status</button>
                            <span class='router-test-hint'>Hanya membaca data lewat SNMP</span>
                        </form>

                        @if ($olive && (int) $olive['olt_id'] === (int) $olt->id)
                            <div class='router-test-result {{ $olive['ok'] ? 'is-success' : 'is-failed' }}' role='status'>
                                <div class='router-test-result-heading'>
                                    <strong>{{ $olive['ok'] ? 'Terbaca' : 'Belum berhasil' }}</strong>
                                    <time datetime='{{ $olive['checked_at'] }}'>
                                        {{ \Illuminate\Support\Carbon::parse($olive['checked_at'])->format('d/m/Y H:i:s T') }}
                                    </time>
                                </div>

                                @if ($olive['ok'])
                                    @php($ports = collect($olive['interfaces']))
                                    <dl class='router-test-data'>
                                        <div><dt>Nama</dt><dd>{{ $olive['name'] }}</dd></div>
                                        <div><dt>Uptime</dt><dd>{{ $olive['uptime'] }}</dd></div>
                                        <div><dt>Port aktif</dt><dd>{{ $ports->where('up', true)->count() }} dari {{ $ports->count() }}</dd></div>
                                    </dl>
                                    <p>{{ $olive['description'] }}</p>
                                    <div class='router-tags'>
                                        @foreach ($ports as $port)
                                            <span>{{ $port['name'] }}: {{ $port['up'] ? 'up' : 'down' }}</span>
                                        @endforeach
                                    </div>
                                    <p>Hasil pemeriksaan sesaat. Untuk status ONU dan redaman, buka Daftar ONU (HSGQ).</p>
                                @else
                                    <p>{{ $olive['message'] }}</p>
                                @endif
                            </div>
                        @endif
                    </article>
                @empty
                    <div class='router-empty'>
                        <h3>Belum ada OLT</h3>
                        <p>Isi formulir di atas untuk menambahkan OLT.</p>
                    </div>
                @endforelse
            </section>
        </div>
    </main>

    @include('partials.billing-launcher')
    <script src='{{ asset('js/billing-launcher.js') }}?v=1795253508806308910' defer></script>
</body>
</html>
