@php
    $labels = [
        'cocok' => ['Cocok', 'onu-online'],
        'perlu_cek' => ['Perlu cek', 'onu-rx-warn'],
        'ambigu' => ['Ambigu', 'onu-rx-warn'],
        'tidak_ada' => ['Tidak ada sesi', 'onu-offline'],
        'tanpa_mac' => ['Tanpa MAC', 'onu-offline'],
    ];
    $filterLink = fn (?string $value) => route('olts.onus.pppoe', array_filter(['olt' => $olt->id, 'status' => $value]));
    $linkedNames = \App\Models\Customer::query()
        ->whereIn('id', $onuById->pluck('customer_id')->filter()->all())
        ->pluck('name', 'id');
    $acceptedDeltas = \App\Services\OnuPppoeMatcher::ACCEPTED_DELTAS;
@endphp
<!DOCTYPE html>
<html lang='id'>
<head>
    @include('partials.favicon')
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <meta name='csrf-token' content='{{ csrf_token() }}'>
    <title>Cocokkan ONU dengan PPPoE | Tagihan dan Management Jaringan</title>
    <link rel='stylesheet' href='{{ asset('css/billing-routers.css') }}?v=1795252022983102024'>
    <link id='billing-theme-css' rel='stylesheet' href='{{ asset('css/billing-theme.css') }}?v=1795252022983102024'>
    <script src='{{ asset('js/billing-theme.js') }}?v=1795252022983102024'></script>
    <link rel='stylesheet' href='{{ asset('css/billing-page-header.css') }}?v=1795252767952418476'>
    <link rel='stylesheet' href='{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}'>
    <link rel='stylesheet' href='{{ asset('css/billing-network-header.css') }}?v=1795253999346304957'>
    <style>
        .onu-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin: 12px 0; }
        .onu-card { display: block; border: 1px solid rgba(128, 128, 128, 0.25); border-radius: 10px; padding: 10px 12px; color: inherit; text-decoration: none; }
        .onu-card.is-active { background: rgba(37, 99, 235, 0.14); border-color: rgba(37, 99, 235, 0.55); }
        .onu-card strong { display: block; font-size: 22px; }
        .onu-card span { font-size: 12px; opacity: 0.7; }
        .onu-table-wrap { overflow-x: auto; }
        .onu-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .onu-table th, .onu-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
        .onu-table small { display: block; opacity: 0.7; }
        .onu-badge { display: inline-block; margin: 0 4px 2px 0; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .onu-online { background: rgba(34, 160, 90, 0.16); color: #1f9d55; }
        .onu-offline { background: rgba(220, 53, 69, 0.16); color: #d6293e; }
        .onu-rx-warn { background: rgba(240, 160, 20, 0.18); color: #b97800; }
        .onu-inline-form { display: inline; margin: 0; }
    </style>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'OLT'])

    <main class='router-page'>
        <div class='router-page-heading'>
            <h1>Cocokkan ONU dengan PPPoE</h1>
            <p>{{ $olt->name }}. Pratinjau hanya membaca. Tombol Tautkan hanya menyimpan tautan ONU ke pelanggan di database aplikasi agar redaman tampil di data pelanggan. Tidak ada perubahan ke OLT maupun MikroTik.</p>
        </div>

        <p><a class='rm-button' href='{{ route('olts.index', ['olt' => $olt->id]) }}'>Kembali ke daftar ONU</a></p>

        @if (session('status'))
            <div class='router-notice' role='status'>{{ session('status') }}</div>
        @endif

        @if (session('error'))
            <div class='router-notice' role='alert'>{{ session('error') }}</div>
        @endif

        @if ($routerCount === 0)
            <div class='router-notice' role='status'>Belum ada router MikroTik terdaftar. Tambahkan router lebih dulu agar sesi PPPoE bisa dibaca.</div>
        @elseif ($failedRouters !== [])
            <div class='router-notice' role='alert'>Router berikut belum terbaca: {{ implode(', ', $failedRouters) }}. Hasil di bawah hanya memakai router yang berhasil dibaca.</div>
        @endif

        @if ($hiddenCount > 0)
            <div class='router-notice' role='status'>{{ $hiddenCount }} baris di luar wilayah Anda disembunyikan.</div>
        @endif

        <p class='router-help'>{{ $sessionCount }} sesi PPPoE terbaca dari {{ $routerCount - count($failedRouters) }} router.</p>

        <form class='onu-inline-form' method='POST' action='{{ route('olts.onus.link', ['olt' => $olt->id]) }}'>
            @csrf
            <button class='rm-button' type='submit'>Tautkan yang cocok ke pelanggan</button>
        </form>

        <div class='onu-cards'>
            @foreach ($labels as $key => $label)
                <a class='onu-card {{ $status === $key ? 'is-active' : '' }}' href='{{ $filterLink($key) }}'>
                    <strong>{{ $stats[$key] }}</strong><span>{{ $label[0] }}</span>
                </a>
            @endforeach
        </div>
        <p class='router-help'><a href='{{ $filterLink(null) }}'>Tampilkan semua</a></p>

        @if ($deltas !== [])
            <p class='router-help'>
                Sebaran selisih oktet terakhir (caller ID dikurangi MAC ONU):
                @foreach ($deltas as $delta => $count)
                    <span class='onu-badge {{ in_array($delta, $acceptedDeltas, true) ? 'onu-online' : 'onu-rx-warn' }}'>{{ sprintf('%+d', $delta) }}: {{ $count }}</span>
                @endforeach
            </p>
        @endif

        @if ($rows === [])
            <div class='router-empty'>
                <h3>Tidak ada baris</h3>
                <p>Tidak ada ONU pada filter ini.</p>
            </div>
        @else
            <div class='onu-table-wrap'>
                <table class='onu-table'>
                    <thead>
                        <tr>
                            <th>ONU</th>
                            <th>Nama ONU sekarang</th>
                            <th>MAC ONU</th>
                            <th>Caller ID sesi</th>
                            <th>Selisih</th>
                            <th>Nama baru (secret)</th>
                            <th>Pelanggan</th>
                            <th>Tertaut</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php
                                $onu = $onuById[$row['id']] ?? null;
                                $session = $row['session'];
                                $matches = $session ? $customers->get($session['name']) : null;
                                $label = $labels[$row['status']];
                            @endphp
                            <tr>
                                <td>{{ $onu ? $onu->pon_port.'/'.$onu->onu_number : '-' }}</td>
                                <td>{{ $onu?->name ?: '-' }}</td>
                                <td>{{ $onu?->mac ?: '-' }}</td>
                                <td>
                                    {{ $session['caller_id'] ?? '-' }}
                                    @if ($session && ! empty($session['router']))
                                        <small>{{ $session['router'] }}</small>
                                    @endif
                                </td>
                                <td>{{ $row['delta'] === null ? '-' : sprintf('%+d', $row['delta']) }}</td>
                                <td>
                                    {{ $session['name'] ?? '-' }}
                                    @if ($row['status'] === 'perlu_cek')
                                        <small>Belum pasti, periksa dulu</small>
                                    @endif
                                    @if ($row['candidates'] !== [])
                                        <small>Kandidat: {{ implode(', ', $row['candidates']) }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($matches)
                                        {{ $matches->first()->name }}
                                        <small>{{ $matches->first()->code }}@if ($matches->count() > 1) (+{{ $matches->count() - 1 }} lain)@endif</small>
                                    @elseif ($session)
                                        <small>Tidak ada pelanggan dengan username ini</small>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>
                                    @if ($onu && $onu->customer_id)
                                        {{ $linkedNames[$onu->customer_id] ?? 'Pelanggan #'.$onu->customer_id }}
                                        <form class='onu-inline-form' method='POST' action='{{ route('olts.onus.unlink', ['olt' => $olt->id, 'onu' => $onu->id]) }}'>
                                            @csrf
                                            @method('DELETE')
                                            <button class='rm-button' type='submit'>Lepas</button>
                                        </form>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td>
                                    <span class='onu-badge {{ $label[1] }}'>{{ $label[0] }}</span>
                                    @if ($row['name_same'])
                                        <span class='onu-badge onu-online'>Nama sudah sama</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class='router-help'>Aturan: caller ID sesi PPPoE dicocokkan dengan MAC ONU lewat selisih oktet terakhir. Selisih yang diterima sebagai Cocok: {{ implode(', ', array_map(fn ($d) => sprintf('%+d', $d), $acceptedDeltas)) }}. Selisih {{ sprintf('%+d', $expectedDelta) }} berlaku walau beberapa ONU berawalan sama. Selisih lain hanya diterima bila lima oktet pertama sama dan hanya ada satu ONU dan satu sesi pada awalan itu. Perlu cek berarti selisihnya di luar daftar. Ambigu berarti ada lebih dari satu kandidat. Tombol Tautkan hanya memproses baris Cocok yang username-nya dimiliki tepat satu pelanggan, dan hanya menulis ke database aplikasi.</p>
    </main>

    @include('partials.billing-launcher')
    <script src='{{ asset('js/billing-launcher.js') }}?v=1795253508806308910' defer></script>
</body>
</html>
