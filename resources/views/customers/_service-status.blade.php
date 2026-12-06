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
            .cu-status.cu-rx-ok { color:var(--ui-success); background:var(--ui-success-bg); border-color:var(--ui-success-line); }
            .cu-status.cu-rx-warn { color:#b45309; background:rgba(245,184,61,.16); border-color:rgba(245,184,61,.45); }
            .cu-status.cu-rx-bad { color:var(--ui-danger); background:var(--ui-danger-bg); border-color:var(--ui-danger-line); }
        </style>
    @endonce
    <span class="cu-status cu-rx-{{ $rxLevel }}" title="{{ $onuRx['at'] ? 'Dibaca '.$onuRx['at'] : '' }}">Redaman: {{ $onuRx['text'] }}</span>
@endif
