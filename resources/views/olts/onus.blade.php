<!DOCTYPE html>
<html lang='id'>
<head>
    @include('partials.favicon')
    <meta charset='utf-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1'>
    <title>ONU {{ $olt->name }} | Tagihan dan Management Jaringan</title>
    <link rel='stylesheet' href='{{ asset('css/billing-routers.css') }}?v=1795252022983102024'>
    <link id='billing-theme-css' rel='stylesheet' href='{{ asset('css/billing-theme.css') }}?v=1795252022983102024'>
    <script src='{{ asset('js/billing-theme.js') }}?v=1795252022983102024'></script>
    <link rel='stylesheet' href='{{ asset('css/billing-page-header.css') }}?v=1795252767952418476'>
    <link rel='stylesheet' href='{{ asset('css/billing-launcher.css') }}?v={{ filemtime(public_path('css/billing-launcher.css')) }}'>
    <link rel='stylesheet' href='{{ asset('css/billing-network-header.css') }}?v=1795253999346304957'>
    <style>
        .onu-table-wrap { overflow-x: auto; }
        .onu-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .onu-table th, .onu-table td { padding: 8px 10px; text-align: left; border-bottom: 1px solid rgba(128, 128, 128, 0.25); white-space: nowrap; }
        .onu-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; }
        .onu-online, .onu-rx-ok { background: rgba(34, 160, 90, 0.16); color: #1f9d55; }
        .onu-offline, .onu-rx-bad { background: rgba(220, 53, 69, 0.16); color: #d6293e; }
        .onu-rx-warn { background: rgba(240, 160, 20, 0.18); color: #b97800; }
        .onu-filter { display: flex; flex-wrap: wrap; gap: 8px; align-items: end; margin: 12px 0; }
        .onu-filter input, .onu-filter select { width: auto; min-width: 140px; }
    </style>
</head>
<body>
    @include('partials.billing-page-header', ['headerTitle' => 'OLT'])

    <main class='router-page'>
        <div class='router-page-heading'>
            <h1>ONU {{ $olt->name }}</h1>
            <p>Daftar ONU dibaca lewat SNMP lalu disimpan di aplikasi. Data diperbarui saat tombol sinkron ditekan.</p>
        </div>

        @if (session('status'))
            <div class='router-notice' role='status'>{{ session('status') }}</div>
        @endif

        @if (session('onu_error'))
            <div class='router-error' role='alert'>{{ session('onu_error') }}</div>
        @endif

        <section class='router-card'>
            <div class='router-card-heading'>
                <h2>Daftar ONU</h2>
                <a class='rm-button' href='{{ route('olts.index') }}'>Kembali ke OLT</a>
            </div>

            <div class='router-tags'>
                <span>{{ $summary['total'] }} ONU</span>
                <span>{{ $summary['online'] }} online</span>
                <span>{{ $summary['offline'] }} tidak online</span>
                <span>Sinkron terakhir: {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->format('d/m/Y H:i') : 'belum pernah' }}</span>
            </div>

            <form class='router-test-form' method='POST' action='{{ route('olts.onus.sync', $olt) }}'>
                @csrf
                <button type='submit' class='router-test-button'>Sinkron ONU</button>
                <span class='router-test-hint'>Hanya membaca data lewat SNMP</span>
            </form>

            <form class='onu-filter' method='GET' action='{{ route('olts.onus', $olt) }}'>
                <div>
                    <label for='onu-q'>Cari nama atau MAC</label>
                    <input id='onu-q' name='q' value='{{ $filters['q'] }}' autocapitalize='none' spellcheck='false'>
                </div>
                <div>
                    <label for='onu-pon'>Port PON</label>
                    <select id='onu-pon' name='pon'>
                        <option value=''>Semua</option>
                        @foreach ($ponPorts as $port)
                            <option value='{{ $port }}' @selected((int) $filters['pon'] === (int) $port)>PON {{ $port }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for='onu-status'>Status</label>
                    <select id='onu-status' name='status'>
                        <option value=''>Semua</option>
                        <option value='online' @selected($filters['status'] === 'online')>Online</option>
                        <option value='offline' @selected($filters['status'] === 'offline')>Tidak online</option>
                    </select>
                </div>
                <button type='submit' class='rm-button'>Terapkan</button>
            </form>

            @if ($onus->isEmpty())
                <div class='router-empty'>
                    <h3>Belum ada data ONU</h3>
                    <p>Tekan Sinkron ONU untuk membaca daftar ONU dari OLT.</p>
                </div>
            @else
                <div class='onu-table-wrap'>
                    <table class='onu-table'>
                        <thead>
                            <tr>
                                <th>ONU</th>
                                <th>Nama</th>
                                <th>MAC</th>
                                <th>Status</th>
                                <th>Rx</th>
                                <th>Perangkat</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($onus as $onu)
                                <tr>
                                    <td>{{ $onu->pon_port }}/{{ $onu->onu_number }}</td>
                                    <td>{{ $onu->name ?: '-' }}</td>
                                    <td>{{ $onu->mac ?: '-' }}</td>
                                    <td>
                                        @if ($onu->status_code === \App\Models\OltOnu::STATUS_ONLINE)
                                            <span class='onu-badge onu-online'>Online</span>
                                        @elseif ($onu->status_code === null)
                                            -
                                        @else
                                            <span class='onu-badge onu-offline'>Tidak online</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($onu->rx_power === null)
                                            -
                                        @else
                                            <span class='onu-badge onu-rx-{{ $onu->rxLevel() }}'>{{ number_format((float) $onu->rx_power, 2, ',', '.') }} dBm</span>
                                        @endif
                                    </td>
                                    <td>{{ trim(($onu->vendor ?? '').' '.($onu->model ?? '')) ?: '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($onus->count() >= $limit)
                    <p class='router-help'>Hanya {{ $limit }} ONU pertama yang ditampilkan. Persempit dengan filter.</p>
                @endif
                <p class='router-help'>Rx kuning di bawah -25 dBm dan merah di bawah -27 dBm. Status selain online ditampilkan sebagai tidak online.</p>
            @endif
        </section>
    </main>

    @include('partials.billing-launcher')
    <script src='{{ asset('js/billing-launcher.js') }}?v=1795253508806308910' defer></script>
</body>
</html>
