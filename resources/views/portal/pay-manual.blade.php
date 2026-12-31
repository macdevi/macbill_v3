@extends('portal.layout')

@section('title', 'Bayar')

@php
    $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
    $bank = (string) $manual['bank'];
    $account = (string) $manual['account'];
    $holder = (string) $manual['holder'];
    $initialAmount = old('amount', $outstanding > 0 ? number_format($outstanding, 0, ',', '.') : '');
    $waText = 'Halo admin, saya '.$customer->name.' ('.$customer->code.') sudah membayar. Mohon dicek.';
@endphp

@section('content')
    @if (session('pay_notice'))
        <div class='pt-alert'>{{ session('pay_notice') }}</div>
    @endif

    @if ($errors->any())
        <div class='pt-alert'>{{ $errors->first() }}</div>
    @endif

    @if ($pending)
        <div class='pt-alert'>
            Konfirmasi Anda sedang diperiksa admin ({{ $pending->created_at?->locale('id')->diffForHumans() }}).
        </div>
    @endif

    <section class='pt-card'>
        <div class='pt-muted'>Sisa tagihan</div>
        <div style='font-size:32px;font-weight:800;line-height:1.1'>{{ $rp($outstanding) }}</div>
        @if ($balance > 0)
            <div class='pt-muted' style='margin-top:6px'>Saldo titip {{ $rp($balance) }}</div>
        @endif
    </section>

    @if ($manual['has_qris'])
        <section class='pt-card' style='margin-top:12px'>
            <h2 style='font-size:16px;margin:0 0 8px'>Bayar dengan QRIS</h2>
            <img src='{{ route('portal.pay.qris') }}' alt='QRIS pembayaran' style='display:block;width:100%;max-width:280px;margin:8px auto'>
            <p class='pt-muted' style='text-align:center'>Masukkan nominal sendiri sesuai tagihan, lalu bayar.</p>
        </section>
    @endif

    @if ($account !== '')
        <section class='pt-card' style='margin-top:12px'>
            <h2 style='font-size:16px;margin:0 0 8px'>Transfer ke rekening {{ $bank }}</h2>
            <div style='font-size:24px;font-weight:800;letter-spacing:1px'>{{ $account }}</div>
            @if ($holder !== '')
                <div>a.n. {{ $holder }}</div>
            @endif
            <button type='button' class='pt-btn' style='margin-top:8px' id='copy-account' data-copy='{{ $account }}'>Salin nomor rekening</button>
            <p class='pt-muted' style='margin-top:8px'>Isi berita transfer dengan kode pelanggan: <b>{{ $customer->code }}</b></p>
        </section>
    @elseif (! $manual['has_qris'])
        <section class='pt-card' style='margin-top:12px'>
            <p class='pt-muted'>Metode pembayaran belum diatur. Hubungi admin.</p>
        </section>
    @endif

    <section class='pt-card' style='margin-top:12px'>
        <h2 style='font-size:16px;margin:0 0 8px'>Sudah bayar?</h2>
        <form method='POST' action='{{ route('portal.pay.confirm') }}'>
            @csrf
            <label class='pt-label' for='amount'>Nominal yang dibayar</label>
            <input class='pt-field' id='amount' name='amount' inputmode='numeric' autocomplete='off' value='{{ $initialAmount }}' required>

            <div class='pt-label' style='margin-top:10px'>Dibayar lewat</div>
            @if ($manual['has_qris'])
                <label style='display:block;margin-bottom:6px'>
                    <input type='radio' name='method' value='qris' @checked(old('method', 'qris') === 'qris')> QRIS
                </label>
            @endif
            @if ($account !== '')
                <label style='display:block;margin-bottom:6px'>
                    <input type='radio' name='method' value='transfer' @checked(old('method', $manual['has_qris'] ? 'qris' : 'transfer') === 'transfer')> Transfer rekening
                </label>
            @endif

            <button type='submit' class='pt-btn' style='width:100%;margin-top:10px'>Saya sudah bayar</button>
            <p class='pt-muted' style='margin-top:8px'>Admin akan mencocokkan dengan mutasi bank. Pembayaran tercatat setelah admin memeriksa.</p>
        </form>

        @if ($wa)
            <a class='pt-btn' style='display:block;text-align:center;margin-top:10px' href='https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}' target='_blank' rel='noopener'>Konfirmasi lewat WhatsApp</a>
        @endif
    </section>

    <script>
        (function () {
            var amount = document.getElementById('amount');
            var copy = document.getElementById('copy-account');

            amount.addEventListener('input', function () {
                var d = amount.value.replace(/\D+/g, '');
                amount.value = d === '' ? '' : d.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            });

            if (copy && navigator.clipboard) {
                copy.addEventListener('click', function () {
                    navigator.clipboard.writeText(copy.dataset.copy);
                    copy.textContent = 'Tersalin';
                });
            }
        })();
    </script>
@endsection
