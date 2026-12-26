@extends('portal.layout')

@section('title', 'Bayar')

@section('content')
    @if ($pending)
        <div class="pt-alert">
            Anda masih punya pembayaran yang menunggu.
            <a href="{{ route('portal.payments.show', $pending->id) }}">Lihat pembayaran</a>
        </div>
    @endif

    <section class="pt-card">
        <h2>Bayar</h2>
        <p class="pt-muted">
            Sisa tagihan Rp{{ number_format($outstanding, 0, ',', '.') }}
            &middot; Saldo titip Rp{{ number_format($balance, 0, ',', '.') }}
        </p>

        <form method="POST" action="{{ route('portal.pay.store') }}">
            @csrf

            <label class="pt-label">Jenis pembayaran</label>
            <label class="pt-radio">
                <input type="radio" name="kind" value="payment" @checked(old('kind', $outstanding > 0 ? 'payment' : 'deposit') === 'payment') @disabled($outstanding <= 0)>
                <span>Bayar tagihan</span>
            </label>
            <label class="pt-radio">
                <input type="radio" name="kind" value="deposit" @checked(old('kind', $outstanding > 0 ? 'payment' : 'deposit') === 'deposit')>
                <span>Titip saldo (dipakai otomatis untuk tagihan berikutnya)</span>
            </label>

            @if ($open->isNotEmpty())
                <label class="pt-label" for="priority_id">Utamakan invoice (opsional)</label>
                <select class="pt-field" id="priority_id" name="priority_id">
                    <option value="">Otomatis, dari yang terlama</option>
                    @foreach ($open as $invoice)
                        <option value="{{ $invoice->id }}" @selected((string) old('priority_id') === (string) $invoice->id)>
                            {{ $invoice->number }} - sisa Rp{{ number_format($invoice->remaining, 0, ',', '.') }}
                        </option>
                    @endforeach
                </select>
            @endif

            <label class="pt-label" for="amount">Nominal (Rp)</label>
            <input class="pt-field" id="amount" name="amount" inputmode="numeric" autocomplete="off"
                   value="{{ old('amount', $outstanding > 0 ? $outstanding : '') }}" required>

            <label class="pt-label">Metode pembayaran</label>
            @foreach ($channels as $code => $channel)
                <label class="pt-radio">
                    <input type="radio" name="channel" value="{{ $code }}" @checked(old('channel', array_key_first($channels)) === $code) required>
                    <span>
                        {{ $channel['label'] }}
                        <span class="pt-muted">
                            (Rp{{ number_format((int) $channel['min'], 0, ',', '.') }} - Rp{{ number_format((int) $channel['max'], 0, ',', '.') }})
                        </span>
                    </span>
                </label>
            @endforeach
            <p class="pt-muted">Biaya layanan pembayaran ditambahkan oleh gateway dan ditampilkan sebelum Anda membayar.</p>

            <p><button type="submit" class="pt-btn">Buat pembayaran</button></p>
        </form>
    </section>
@endsection
