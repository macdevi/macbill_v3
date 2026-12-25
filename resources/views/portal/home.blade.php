@extends('portal.layout')

@section('title', 'Ringkasan')

@section('content')
    <section class="pt-card">
        <h2>{{ $customer->name }}</h2>
        <p class="pt-muted">{{ $customer->code }} &middot; Paket {{ $packageName }}</p>
    </section>

    <div class="pt-grid">
        <div class="pt-stat">
            <span>Sisa tagihan</span>
            <strong>Rp{{ number_format($outstanding, 0, ',', '.') }}</strong>
            <span>{{ $openCount }} invoice belum lunas</span>
        </div>
        <div class="pt-stat">
            <span>Jatuh tempo terdekat</span>
            <strong>{{ $nextDue ? $nextDue->format('d/m/Y') : '-' }}</strong>
        </div>
        <div class="pt-stat">
            <span>Saldo titip</span>
            <strong>Rp{{ number_format($balance, 0, ',', '.') }}</strong>
        </div>
    </div>

    <p><a class="pt-btn" href="{{ route('portal.pay') }}">Bayar sekarang</a></p>
@endsection
