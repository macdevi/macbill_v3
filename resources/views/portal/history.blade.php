@extends('portal.layout')

@section('title', 'Riwayat')

@section('content')
    <section class="pt-card">
        <h2>Riwayat pembayaran</h2>

        @if ($receipts->isEmpty())
            <p>Belum ada pembayaran.</p>
        @else
            <table class="pt-table">
                <thead>
                    <tr><th>Nota</th><th>Tanggal</th><th>Jumlah</th><th>Metode</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($receipts as $receipt)
                        <tr>
                            <td><a href="{{ route('portal.receipts.show', $receipt->id) }}">NOTA-{{ str_pad((string) $receipt->id, 8, '0', STR_PAD_LEFT) }}</a></td>
                            <td>{{ $receipt->paid_on->format('d/m/Y') }}</td>
                            <td>Rp{{ number_format((int) $receipt->amount, 0, ',', '.') }}</td>
                            <td>{{ match ($receipt->method) { 'cash' => 'Tunai', 'qris' => 'QRIS', 'minimarket' => 'Minimarket', 'va' => 'Virtual Account', default => 'Transfer bank' } }}</td>
                            <td>{{ $receipt->status === 'void' ? 'Dibatalkan' : 'Diterima' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
