@extends('portal.layout')

@section('title', 'Tagihan')

@section('content')
    <section class="pt-card">
        <h2>Tagihan</h2>
        <p class="pt-muted">Invoice terbaru milik {{ $customer->code }}.</p>

        @if ($invoices->isEmpty())
            <p>Belum ada tagihan.</p>
        @else
            <table class="pt-table">
                <thead>
                    <tr><th>Invoice</th><th>Periode</th><th>Jatuh tempo</th><th>Total</th><th>Sisa</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td>{{ $invoice->number }}</td>
                            <td>{{ $invoice->period_start->format('d/m/Y') }} - {{ $invoice->period_end->format('d/m/Y') }}</td>
                            <td>{{ $invoice->due_on->format('d/m/Y') }}</td>
                            <td>Rp{{ number_format((int) $invoice->total, 0, ',', '.') }}</td>
                            <td>Rp{{ number_format($invoice->remaining, 0, ',', '.') }}</td>
                            <td>{{ $invoice->status_label }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
