@extends('portal.layout')

@section('title', 'Tagihan')

@section('content')
    @include('portal.partials.billing-tabs', ['active' => 'invoices'])

    <p class="pt-muted" style="margin:0 0 10px;font-size:13px">Invoice terbaru milik {{ $customer->code }}.</p>

    @php $today = \Carbon\CarbonImmutable::now(\App\Services\InvoicePeriod::TZ)->toDateString(); @endphp

    @forelse ($invoices as $invoice)
        @php
            $open = in_array($invoice->status, ['unpaid', 'partial'], true);
            $late = $open && $invoice->due_on->toDateString() < $today;
            $accent = match (true) {
                $late => '#dc2626',
                $open => '#f59e0b',
                default => '#16a34a',
            };
            $tone = match (true) {
                $late => 'bad',
                $open => 'warn',
                default => 'ok',
            };
        @endphp
        <section class="bl-item" style="--a:{{ $accent }}">
            <div class="bl-row">
                <span class="bl-no">{{ $invoice->number }}</span>
                <span class="bl-badge {{ $tone }}">{{ $late ? 'Terlambat' : $invoice->status_label }}</span>
            </div>
            <small class="bl-sub">{{ $invoice->period_start->format('d/m/Y') }} - {{ $invoice->period_end->format('d/m/Y') }}</small>
            <div class="bl-row" style="margin-top:8px">
                <div>
                    <small class="bl-sub">{{ $open ? 'Sisa tagihan' : 'Total' }}</small>
                    <span class="bl-amt">Rp{{ number_format($open ? $invoice->remaining : (int) $invoice->total, 0, ',', '.') }}</span>
                </div>
                @if ($open)
                    <a class="bl-pay" href="{{ route('portal.pay') }}">Bayar</a>
                @endif
            </div>
            <small class="bl-sub" style="margin-top:6px">
                Total Rp{{ number_format((int) $invoice->total, 0, ',', '.') }}
                &middot; Jatuh tempo <span @class(['bl-late' => $late])>{{ $invoice->due_on->format('d/m/Y') }}</span>
            </small>
        </section>
    @empty
        <p class="pt-muted">Belum ada tagihan.</p>
    @endforelse
@endsection
