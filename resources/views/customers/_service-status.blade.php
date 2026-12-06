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
    $rxClass = 'is-active';

    if ($onuRx) {
        $rxClass = match ($onuRx['level']) {
            'bad' => 'cu-life-stopped',
            'warn' => 'cu-life-pending',
            default => 'is-active',
        };
    }
@endphp
<span class="cu-status {{ $serviceClass }}">Layanan: {{ $serviceLabel }}</span>
@if($onuRx)
    <span class="cu-status {{ $rxClass }}" title="{{ $onuRx['at'] ? 'Dibaca '.$onuRx['at'] : '' }}">Redaman: {{ $onuRx['text'] }}</span>
@endif
