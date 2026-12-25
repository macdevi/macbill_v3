@extends('portal.layout')

@section('title', 'Pembayaran')

@section('content')
    @if ($payment->status === 'pending')
        @push('head')
            <meta http-equiv="refresh" content="20">
        @endpush
    @endif

    <section class="pt-card">
        <h2>
            @switch($payment->status)
                @case('paid') Pembayaran diterima @break
                @case('pending') Menunggu pembayaran @break
                @case('expired') Pembayaran kedaluwarsa @break
                @case('refund_flagged') Pembayaran sedang ditinjau @break
                @default Pembayaran gagal
            @endswitch
        </h2>
        <p class="pt-muted">{{ $channelLabel }} &middot; {{ $payment->kind === 'deposit' ? 'Titip saldo' : 'Bayar tagihan' }}</p>

        <table class="pt-table">
            <tr><th>Nominal</th><td>Rp{{ number_format((int) $payment->amount, 0, ',', '.') }}</td></tr>
            <tr><th>Biaya layanan</th><td>Rp{{ number_format((int) $payment->fee_customer, 0, ',', '.') }}</td></tr>
            <tr><th>Total yang dibayar</th><td><strong>Rp{{ number_format((int) $payment->total_amount, 0, ',', '.') }}</strong></td></tr>
            @if ($payment->expired_at)
                <tr><th>Batas waktu</th><td>{{ $payment->expired_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td></tr>
            @endif
        </table>
    </section>

    @if ($payment->status === 'pending')
        <section class="pt-card">
            @if ($payment->qr_url)
                <p>Pindai kode QR dengan aplikasi pembayaran Anda.</p>
                <p><img src="{{ $payment->qr_url }}" alt="Kode QRIS" width="260" height="260"></p>
            @endif
            @if ($payment->pay_code)
                <p>{{ str_ends_with((string) $payment->method_code, '_VA') ? 'Nomor Virtual Account' : 'Kode pembayaran minimarket' }}:</p>
                <p><strong style="font-size:24px;letter-spacing:2px">{{ $payment->pay_code }}</strong></p>
                <p class="pt-muted">Sebutkan kode ini di kasir, lalu bayar sesuai total di atas.</p>
            @endif
            @if ($payment->checkout_url)
                <p><a href="{{ $payment->checkout_url }}" target="_blank" rel="noopener">Buka halaman pembayaran</a></p>
            @endif
            <p class="pt-muted">Halaman ini diperbarui otomatis setelah pembayaran Anda diterima.</p>
        </section>
    @endif

    @if ($payment->status === 'paid')
        @if ($payment->receipt_id)
            <p><a class="pt-btn" href="{{ route('portal.receipts.show', $payment->receipt_id) }}">Lihat nota</a></p>
        @endif
        @if ($proofUrl)
            <p><a class="pt-btn" href="{{ $proofUrl }}" target="_blank" rel="noopener">Kirim bukti ke admin wilayah</a></p>
        @endif
    @endif

    @if (in_array($payment->status, ['expired', 'failed'], true))
        <p><a class="pt-btn" href="{{ route('portal.pay') }}">Buat pembayaran baru</a></p>
    @endif
@endsection
