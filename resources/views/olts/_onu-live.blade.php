@php
    $link = fn (array $extra = []) => route('olts.index', array_filter(
        array_merge(['olt' => $olt->id, 'pon' => $filters['pon'], 'status' => $filters['status'], 'q' => $filters['q']], $extra),
        fn ($value) => $value !== null && $value !== '' && $value !== 0,
    ));
@endphp
@php
    $portCount = max((int) ($olt->pon_ports ?? 0), (int) ($ponPorts->max() ?? 0));
    $ports = $portCount > 0 ? range(1, $portCount) : [];
    $uncertain = $olt->onuDataUncertain();
    $syncedAt = $olt->last_synced_at ?? ($lastSync ? \Illuminate\Support\Carbon::parse($lastSync) : null);
    $age = $syncedAt ? max(0, now()->timestamp - $syncedAt->timestamp) : null;
    $ageText = match (true) {
        $age === null => 'belum pernah',
        $age < 60 => $age.' detik lalu',
        $age < 3600 => intdiv($age, 60).' menit lalu',
        $age < 86400 => intdiv($age, 3600).' jam lalu',
        default => intdiv($age, 86400).' hari lalu',
    };
    $ageColor = $age === null || $age > 300 ? '#dc2626' : '#16a34a';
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

@if ($olt->failing_since)
    <div class='router-test-result is-failed' role='alert'>
        <strong>OLT tidak terjangkau sejak {{ $olt->failing_since->format('d/m/Y H:i') }}.</strong>
        <p>Status dan sinyal di bawah adalah data terakhir yang berhasil dibaca, jadi belum tentu sesuai kondisi sekarang.</p>
    </div>
@elseif ($olt->needs_resync)
    <div class='router-test-result' role='status'>
        <strong>Pengaturan OLT berubah.</strong>
        <p>Daftar ONU di bawah masih data lama dan tidak pasti sampai sinkronisasi berikutnya berhasil.</p>
    </div>
@endif

@if ($olt->empty_suspect)
    <div class='router-test-result is-failed' role='alert'>
        <strong>OLT mengembalikan 0 ONU.</strong>
        <p>{{ $olt->last_sync_error }}</p>
        @if (auth()->user()?->isSuperAdmin())
            <form method='POST' action='{{ route('olts.onus.clear', $olt) }}' onsubmit='return confirm("Hapus semua data ONU OLT ini dari aplikasi? Tautan pelanggan ikut terlepas.")'>
                @csrf
                @method('DELETE')
                <button type='submit' class='rm-button rm-danger'>Kosongkan data</button>
            </form>
        @endif
    </div>
@endif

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

<p class='router-help'>Diperbarui <strong style='color: {{ $ageColor }}'>{{ $ageText }}</strong>@if ($syncedAt) ({{ $syncedAt->format('d/m/Y H:i:s') }})@endif</p>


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
                    <th>Pelanggan</th>
                    <th>Merk</th>
                    <th>Perangkat</th>
                    <th>Jarak</th>
                    <th>Rx</th>
                    <th>MAC</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($onus as $onu)
                    <tr>
                        <td>{{ $onu->pon_port }}/{{ $onu->onu_number }}</td>
                        <td>
                            @if ($uncertain)
                                <span class='onu-badge' style='display: inline-block; width: 10px; height: 10px; padding: 0; border-radius: 50%; background: #9ca3af;' title='Tidak pasti: OLT belum terbaca' aria-label='Tidak pasti'></span>
                            @elseif ($onu->status_code === \App\Models\OltOnu::STATUS_ONLINE)
                                <span class='onu-badge onu-online' title='Online' aria-label='Online'></span>
                            @elseif ($onu->status_code === null)
                                -
                            @else
                                <span class='onu-badge onu-offline' title='Tidak online' aria-label='Tidak online'></span>
                            @endif
                        </td>
                        <td>
                            @if ($onu->customer)
                                {{ $onu->customer->name }}
                                @if ($onu->customer->pppoe_username)
                                    <br><small>{{ $onu->customer->pppoe_username }}</small>
                                @endif
                            @elseif (($scoped ?? false) && $onu->customer_id !== null)
                                <span style='opacity: 0.55;' title='Tertaut ke pelanggan di luar akses Anda'>-</span>
                            @else
                                <span style='opacity: 0.55;' title='Nama dari OLT, belum tertaut ke pelanggan'>{{ $onu->name ?: '-' }}</span>
                            @endif
                        </td>
                        <td>{{ \App\Services\OnuDeviceCatalog::brand($onu->vendor) }}</td>
                        <td>{{ \App\Services\OnuDeviceCatalog::model($onu->model) }}</td>
                        <td>{{ $onu->distance_m ? number_format($onu->distance_m, 0, ',', '.').' m' : '-' }}</td>
                        <td>
                            @if ($onu->rx_power === null)
                                -
                            @else
                                <span class='onu-badge onu-rx-{{ $onu->rxLevel() }}' @if ($uncertain) style='opacity: 0.5;' @endif>{{ number_format((float) $onu->rx_power, 2, ',', '.') }} dBm</span>
                            @endif
                        </td>
                        <td>{{ $onu->mac ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if ($onus->count() >= $limit)
        <p class='router-help'>Hanya {{ $limit }} ONU pertama yang ditampilkan. Persempit dengan filter.</p>
    @endif
    <p class='router-help'>Rx kuning di bawah -25 dBm dan merah di bawah -27 dBm. Status selain online ditampilkan sebagai tidak online. Titik abu-abu berarti status tidak pasti karena OLT belum terbaca.</p>
@endif
