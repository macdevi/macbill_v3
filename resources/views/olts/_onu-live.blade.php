@php
    $link = fn (array $extra = []) => route('olts.index', array_filter(
        array_merge(['olt' => $olt->id, 'pon' => $filters['pon'], 'status' => $filters['status'], 'q' => $filters['q']], $extra),
        fn ($value) => $value !== null && $value !== '' && $value !== 0,
    ));
@endphp
@if (auth()->user()?->isSuperAdmin())
    <p><a class='rm-button' href='{{ route('olts.onus.pppoe', $olt) }}'>Cocokkan dengan PPPoE (pratinjau)</a></p>
@endif

<div class='onu-cards'>
    @php($toggle = fn (string $value) => $filters['status'] === $value ? null : $value)
    <a data-live href='{{ $link(['status' => null]) }}' class='onu-card {{ $filters['status'] === '' ? 'is-active' : '' }}'><span>Total ONU</span><strong>{{ $summary['total'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('online')]) }}' class='onu-card is-ok {{ $filters['status'] === 'online' ? 'is-active' : '' }}'><span>Online</span><strong class='onu-text-ok'>{{ $summary['online'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('offline')]) }}' class='onu-card is-bad {{ $filters['status'] === 'offline' ? 'is-active' : '' }}'><span>Tidak online</span><strong class='onu-text-bad'>{{ $summary['offline'] }}</strong></a>
    <a data-live href='{{ $link(['status' => $toggle('rx_bad')]) }}' class='onu-card is-warn {{ $filters['status'] === 'rx_bad' ? 'is-active' : '' }}'><span>Rx di bawah -27 dBm</span><strong class='onu-text-warn'>{{ $summary['rx_bad'] }}</strong></a>
</div>

<p class='router-help'>Data per {{ $lastSync ? \Illuminate\Support\Carbon::parse($lastSync)->format('d/m/Y H:i:s') : 'belum ada' }}</p>

<nav class='onu-pons' aria-label='Port PON'>
    <a data-live href='{{ $link(['pon' => null]) }}' class='{{ (int) $filters['pon'] === 0 ? 'is-active' : '' }}'>Semua</a>
    @foreach ($ponPorts as $port)
        <a data-live href='{{ $link(['pon' => $port]) }}' class='{{ (int) $filters['pon'] === (int) $port ? 'is-active' : '' }}'>PON {{ $port }}</a>
    @endforeach
</nav>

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
