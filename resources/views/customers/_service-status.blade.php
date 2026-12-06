@php
    $statusAction = $customer->relationLoaded('networkAction')
        ? $customer->networkAction
        : null;

    $statusPause = $customer->relationLoaded('billingPause')
        ? $customer->billingPause
        : null;

    if ($statusAction) {
        $serviceLabel = $statusAction->status === 'uncertain'
            ? 'Perlu pemeriksaan'
            : 'Sedang diproses';
        $serviceClass = 'cu-life-pending';
    } elseif ($customer->service_status === 'stopped') {
        $serviceLabel = 'Berhenti';
        $serviceClass = 'cu-life-stopped';
    } elseif ($statusPause) {
        $serviceLabel = 'Terisolir';
        $serviceClass = 'cu-life-isolated';
    } else {
        $serviceLabel = 'Aktif';
        $serviceClass = 'is-active';
    }

    $onuRx = \App\Services\CustomerOnuRx::for((int) $customer->id);
    $rxLevel = 'ok';

    if ($onuRx && in_array($onuRx['level'], ['ok', 'warn', 'bad'], true)) {
        $rxLevel = $onuRx['level'];
    }
@endphp
<span class="cu-status {{ $serviceClass }}">Layanan: {{ $serviceLabel }}</span>
@if($onuRx)
    @once
        <style>
            .cu-status.cu-rx-ok,
            .cu-status.cu-rx-warn,
            .cu-status.cu-rx-bad,
            .cu-card .cu-state .cu-status.cu-rx-ok,
            .cu-card .cu-state .cu-status.cu-rx-warn,
            .cu-card .cu-state .cu-status.cu-rx-bad {
                padding:0 !important;
                border:0 !important;
                border-radius:0 !important;
                background:transparent !important;
                box-shadow:none !important;
                font-size:11px;
                font-weight:700;
            }
            .cu-status.cu-rx-ok,
            .cu-card .cu-state .cu-status.cu-rx-ok { color:#16a34a !important; }
            .cu-status.cu-rx-warn,
            .cu-card .cu-state .cu-status.cu-rx-warn { color:#eab308 !important; }
            .cu-status.cu-rx-bad,
            .cu-card .cu-state .cu-status.cu-rx-bad { color:#dc2626 !important; }
        </style>
    @endonce
    <span class="cu-status cu-rx-{{ $rxLevel }}" title="{{ $onuRx['at'] ? 'Dibaca '.$onuRx['at'] : '' }}">Redaman: {{ $onuRx['text'] }}</span>
@endif
