@extends('portal.layout')

@section('title', 'Pembayaran')

@section('content')
    @php
        $state = $payment->status;
        $isVa = str_ends_with((string) $payment->method_code, '_VA');
        $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
    @endphp

    <style>
        .pay-steps{display:flex;gap:6px;list-style:none;margin:0 0 14px;padding:0;font-size:12px}
        .pay-steps li{flex:1;text-align:center;padding:8px 4px;border-radius:8px;border:1px solid rgba(128,128,128,.35);opacity:.6}
        .pay-steps li.done{opacity:1;border-color:#16a34a;color:#16a34a}
        .pay-steps li.now{opacity:1;border-color:#d97706;color:#d97706;font-weight:700}
        .pay-steps li.fail{opacity:1;border-color:#dc2626;color:#dc2626;font-weight:700}
        .pay-banner{padding:14px;border-radius:10px;border:1px solid rgba(128,128,128,.35);margin-bottom:12px}
        .pay-banner h2{margin:0 0 4px;font-size:18px}
        .pay-banner p{margin:0}
        .pay-banner.wait{border-color:#d97706}
        .pay-banner.ok{border-color:#16a34a}
        .pay-banner.bad{border-color:#dc2626}
        .pay-left{font-size:26px;font-weight:700;letter-spacing:1px}
        .pay-help{margin:8px 0 0;padding-left:20px;line-height:1.6}
    </style>

    <ol class="pay-steps" aria-label="Tahapan pembayaran">
        <li class="done">1. Pilih metode</li>
        <li class="{{ $state === 'paid' ? 'done' : ($state === 'pending' ? 'now' : 'fail') }}">2. Bayar</li>
        <li class="{{ $state === 'paid' ? 'done' : '' }}">3. Selesai</li>
    </ol>

    @if ($state === 'pending')
        <section class="pay-banner wait" role="status">
            <h2>Menunggu pembayaran</h2>
            <p>Selesaikan pembayaran {{ $rp($payment->total_amount) }} lewat {{ $channelLabel }}.</p>
            @if ($payment->expired_at)
                <p class="pt-muted" style="margin-top:8px">Sisa waktu</p>
                <div class="pay-left" id="pay-left" aria-live="off">--:--</div>
                <p class="pt-muted">Batas {{ $payment->expired_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
            @endif
        </section>
    @elseif ($state === 'paid')
        <section class="pay-banner ok" role="status">
            <h2>Pembayaran berhasil</h2>
            <p>{{ $rp($payment->amount) }} sudah dicatat di akun Anda. Rinciannya ada di nota.</p>
        </section>
    @elseif ($state === 'expired')
        <section class="pay-banner bad" role="status">
            <h2>Waktu pembayaran habis</h2>
            <p>Buat pembayaran baru bila Anda belum membayar. Bila Anda sudah terlanjur membayar, dana tetap dicatat otomatis begitu diterima.</p>
        </section>
    @elseif ($state === 'refund_flagged')
        <section class="pay-banner bad" role="status">
            <h2>Pembayaran sedang ditinjau</h2>
            <p>Admin sedang memeriksa pembayaran ini. Hubungi admin wilayah bila perlu.</p>
        </section>
    @else
        <section class="pay-banner bad" role="status">
            <h2>Pembayaran gagal</h2>
            <p>Pembayaran ini tidak dapat diselesaikan. Silakan buat pembayaran baru.</p>
        </section>
    @endif

    <section class="pt-card">
        <p class="pt-muted">{{ $channelLabel }} &middot; {{ $payment->kind === 'deposit' ? 'Titip saldo' : 'Bayar tagihan' }}</p>
        <table class="pt-table">
            <tr><th>Nominal</th><td>{{ $rp($payment->amount) }}</td></tr>
            <tr><th>Biaya layanan</th><td>{{ $rp($payment->fee_customer) }}</td></tr>
            <tr><th>Total yang dibayar</th><td><strong>{{ $rp($payment->total_amount) }}</strong></td></tr>
        </table>
    </section>

    @if ($state === 'pending')
        <section class="pt-card">
            @if ($payment->qr_url)
                <p><strong>Cara membayar dengan QRIS</strong></p>
                <ol class="pay-help">
                    <li>Buka aplikasi e-wallet atau mobile banking yang mendukung QRIS.</li>
                    <li>Pindai kode QR di bawah.</li>
                    <li>Pastikan totalnya {{ $rp($payment->total_amount) }}, lalu konfirmasi.</li>
                    <li>Tunggu sebentar. Halaman ini berubah sendiri saat pembayaran terdeteksi.</li>
                </ol>
                <p><img src="{{ $payment->qr_url }}" alt="Kode QRIS" width="260" height="260"></p>
            @endif

            @if ($payment->pay_code)
                @if ($isVa)
                    <p><strong>Cara membayar dengan Virtual Account</strong></p>
                    <ol class="pay-help">
                        <li>Buka mobile banking atau ATM, pilih transfer ke Virtual Account.</li>
                        <li>Masukkan nomor di bawah dan pastikan totalnya {{ $rp($payment->total_amount) }}.</li>
                        <li>Selesaikan pembayaran. Halaman ini berubah sendiri saat terdeteksi.</li>
                    </ol>
                    <p class="pt-muted">Nomor Virtual Account</p>
                @else
                    <p><strong>Cara membayar di minimarket</strong></p>
                    <ol class="pay-help">
                        <li>Datang ke kasir dan sebutkan kode di bawah.</li>
                        <li>Bayar sesuai total {{ $rp($payment->total_amount) }} dan simpan struknya.</li>
                        <li>Pembayaran tercatat beberapa saat setelah kasir menyelesaikannya.</li>
                    </ol>
                    <p class="pt-muted">Kode pembayaran</p>
                @endif
                <p><strong style="font-size:24px;letter-spacing:2px">{{ $payment->pay_code }}</strong></p>
            @endif

            @if ($payment->checkout_url)
                <p><a href="{{ $payment->checkout_url }}" target="_blank" rel="noopener">Buka halaman pembayaran</a></p>
            @endif

            <div id="pay-live"
                data-url="{{ route('portal.payments.status', $payment->id) }}"
                data-expires="{{ $payment->expired_at ? $payment->expired_at->getTimestamp() : 0 }}"
                data-now="{{ now()->getTimestamp() }}">
                <p><button type="button" class="pt-btn" id="pay-check">Saya sudah bayar, cek status</button></p>
                <p class="pt-muted" id="pay-msg" role="status"></p>
            </div>
        </section>

        <script>
        (function () {
            var el = document.getElementById('pay-live');
            if (!el) return;
            var url = el.dataset.url, btn = document.getElementById('pay-check'), msg = document.getElementById('pay-msg');
            var out = document.getElementById('pay-left');
            var exp = parseInt(el.dataset.expires, 10) * 1000;
            var off = parseInt(el.dataset.now, 10) * 1000 - Date.now();
            var busy = false, expiredChecked = false;

            function check(manual) {
                if (busy) return;
                busy = true;
                if (manual) { btn.disabled = true; msg.textContent = 'Memeriksa...'; }
                fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                    .then(function (d) {
                        if (d.status !== 'pending') { location.reload(); return; }
                        if (manual) msg.textContent = 'Belum ada pembayaran yang terdeteksi. Coba lagi beberapa saat setelah membayar.';
                    })
                    .catch(function () { if (manual) msg.textContent = 'Gagal memeriksa. Coba lagi.'; })
                    .finally(function () { busy = false; if (manual) btn.disabled = false; });
            }

            function tick() {
                if (!out || !exp) return;
                var s = Math.max(0, Math.floor((exp - (Date.now() + off)) / 1000));
                var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
                out.textContent = (h ? h + ':' : '') + String(m).padStart(2, '0') + ':' + String(x).padStart(2, '0');
                if (s === 0 && !expiredChecked) { expiredChecked = true; check(false); }
            }

            btn.addEventListener('click', function () { check(true); });
            setInterval(function () { if (!document.hidden) check(false); }, 5000);
            setInterval(tick, 1000);
            tick();
        })();
        </script>
    @endif

    @if ($state === 'paid')
        @if ($payment->receipt_id)
            <p><a class="pt-btn" href="{{ route('portal.receipts.show', $payment->receipt_id) }}">Lihat nota</a></p>
        @endif
        @if ($proofUrl)
            <p><a class="pt-btn" href="{{ $proofUrl }}" target="_blank" rel="noopener">Kirim bukti ke admin wilayah</a></p>
        @endif
    @endif

    @if (in_array($state, ['expired', 'failed'], true))
        <p><a class="pt-btn" href="{{ route('portal.pay') }}">Buat pembayaran baru</a></p>
    @endif
@endsection
