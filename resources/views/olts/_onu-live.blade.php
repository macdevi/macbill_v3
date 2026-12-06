@php
    $link = fn (array $extra = []) => route('olts.index', array_filter(
        array_merge(['olt' => $olt->id, 'pon' => $filters['pon'], 'status' => $filters['status'], 'q' => $filters['q']], $extra),
        fn ($value) => $value !== null && $value !== '' && $value !== 0,
    ));
@endphp
@php
    $portCount = max((int) ($olt->pon_ports ?? 0), (int) ($ponPorts->max() ?? 0));
    $ports = $portCount > 0 ? range(1, $portCount) : [];
@endphp
<div class='olt-device' role='group' aria-label='Port PON'>
    <div class='olt-device-brand'>
        <strong>{{ $olt->name }}</strong>
        <span>{{ \App\Models\Olt::VENDORS[$olt->vendor] ?? $olt->vendor }} &middot; SNMP v{{ $olt->snmp_version }}@if ($olt->wilayah?->name) &middot; {{ $olt->wilayah->name }}@endif</span>
        <small>{{ $olt->host }} &middot; UDP {{ $olt->snmp_port }}</small>
    </div>
    <div class='olt-device-ports'>
        <a data-live href='{{ $link(['pon' => null]) }}' class='olt-port olt-port-all {{ (int) $filters['pon'] === 0 ? 'is-active' : '' }}'>
            <i class='olt-led is-all'></i><b>Semua</b><small>{{ $summary['online'] }}/{{ $summary['total'] }}</small>
        </a>
        @foreach ($ports as $port)
            @php
                $stat = $ponStats[$port] ?? null;
                $total = (int) ($stat->total ?? 0);
                $up = (int) ($stat->online ?? 0);
                $tone = $up > 0 ? 'is-up' : 'is-empty';
                $isActive = (int) $filters['pon'] === (int) $port;
            @endphp
            <a data-live href='{{ $link(['pon' => $isActive ? null : $port]) }}' class='olt-port {{ $tone }} {{ $isActive ? 'is-active' : '' }}' title='PON {{ $port }}: {{ $up }} online dari {{ $total }} ONU'>
                <i class='olt-led' style='animation-delay: -{{ number_format(($port * 37 % 140) / 100, 2, '.', '') }}s'></i><b>PON {{ $port }}</b><small>{{ $up }}/{{ $total }}</small>
            </a>
        @endforeach
    </div>
    <button type='button' class='olt-gear-btn' data-open='olt-edit' aria-label='Pengaturan OLT' title='Pengaturan OLT'>&#9881;</button>
</div>
<div class='onu-search'>
    <label for='onu-q'>Cari nama atau MAC</label>
    <input id='onu-q' type='search' value='{{ $filters['q'] }}' placeholder='Ketik nama atau MAC' autocomplete='off' autocapitalize='none' spellcheck='false'>
</div>

@if (auth()->user()?->isSuperAdmin())
    <p><a class='rm-button' href='{{ route('olts.onus.pppoe', $olt) }}'>Cocokkan dengan PPPoE (pratinjau)</a></p>
@endif

<div class='onu-cards'>
    @php $toggle = fn (string $value) => $filters['status'] === $value ? null : $value; @endphp
    <a data-live href='{{ $link(['status' => null]) }}' class='onu-card {{ $filters['status'] === '' ? 'is-active' : '' }}'><span>Total ONU</span><strong>{{ $summary['total'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('online')]) }}' class='onu-card is-ok {{ $filters['status'] === 'online' ? 'is-active' : '' }}'><span>Online</span><strong class='onu-text-ok'>{{ $summary['online'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('offline')]) }}' class='onu-card is-bad {{ $filters['status'] === 'offline' ? 'is-active' : '' }}'><span>Tidak online</span><strong class='onu-text-bad'>{{ $summary['offline'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('rx_bad')]) }}' class='onu-card is-warn {{ $filters['status'] === 'rx_bad' ? 'is-active' : '' }}'><span>Perlu perhatian</span><strong class='onu-text-warn'>{{ $summary['rx_bad'] }}</strong></a>
</div>

<p class='router-help'>Data per {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->format('d/m/Y H:i:s') : 'belum ada' }}</p>


@if ($onus->isEmpty())
    <div class='router-empty'>
        <h3>{{ $summary['total'] === 0 ? 'Belum ada data ONU' : 'Tidak ada ONU yang cocok' }}</h3>
        <p>{{ $summary['total'] === 0 ? 'Data muncul setelah sinkron pertama selesai.' : 'Ubah atau hapus filter untuk melihat ONU lain.' }}</p>
    </div>
@else
    <div class='onu-table-wrap'>
        <table class='onu-table'>
            <thead>
                <tr>
                    <th>ONU</th>
                    <th>Status</th>
                    <th>Nama</th>
                    <th>Rx</th>
                    <th>MAC</th>
                    <th>Perangkat</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($onus as $onu)
                    <tr>
                        <td>{{ $onu->pon_port }}/{{ $onu->onu_number }}</td>
                        <td>
                            @if ($onu->status_code === \App\Models\OltOnu::STATUS_ONLINE)
                                <span class='onu-badge onu-online' title='Online' aria-label='Online'></span>
                            @elseif ($onu->status_code === null)
                                -
                            @else
                                <span class='onu-badge onu-offline' title='Tidak online' aria-label='Tidak online'></span>
                            @endif
                        </td>
                        <td>{{ $onu->name ?: '-' }}</td>
                        <td>
                            @if ($onu->rx_power === null)
                                -
                            @else
                                <span class='onu-badge onu-rx-{{ $onu->rxLevel() }}'>{{ number_format((float) $onu->rx_power, 2, ',', '.') }} dBm</span>
                            @endif
                        </td>
                        <td>{{ $onu->mac ?: '-' }}</td>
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
