@extends('portal.layout')

@section('title', 'Pembayaran')

@section('content')
    @php
        $state = $payment->status;
        $isVa = str_ends_with((string) $payment->method_code, '_VA');
        $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
        $batas = $payment->expired_at ? $payment->expired_at->timezone('Asia/Jakarta')->format('H.i') : null;
    @endphp

    <style>
        .pay{max-width:420px;margin:0 auto;text-align:center;font-size:15px;line-height:1.5}
        .pay .st{display:inline-block;border-radius:99px;padding:3px 12px;font-size:13px;font-weight:600;background:#fef3c7;color:#92400e}
        .pay .st.ok{background:#dcfce7;color:#166534}
        .pay .st.bad{background:#fee2e2;color:#991b1b}
        .pay .tot{font-size:34px;font-weight:800;margin:6px 0 2px}
        .pay .muted{color:#6b7280;font-size:13px}
        .pay .qrbox{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:10px;margin:14px auto;width:260px;max-width:100%}
        .pay .qrbox img{display:block;width:100%;height:auto}
        .pay .btn{display:block;width:100%;box-sizing:border-box;padding:14px;border-radius:12px;font-size:16px;font-weight:600;text-align:center;text-decoration:none;cursor:pointer;margin-top:10px;border:1px solid #d1d5db;background:#fff;color:#111}
        .pay .btn.p{background:#16a34a;border-color:#16a34a;color:#fff}
        .pay .code{font-size:28px;font-weight:800;letter-spacing:2px;word-break:break-all;margin:12px 0 0}
        .pay .tuto{text-align:left;margin-top:22px;padding-top:16px;border-top:1px solid #e5e7eb}
        .pay .tuto h3{margin:0 0 8px;font-size:16px}
        .pay .tuto ol{list-style:none;counter-reset:s;margin:0;padding:0}
        .pay .tuto li{counter-increment:s;position:relative;padding:6px 0 6px 38px;min-height:28px}
        .pay .tuto li:before{content:counter(s);position:absolute;left:0;top:5px;width:26px;height:26px;border-radius:50%;background:#16a34a;color:#fff;font-weight:700;font-size:14px;text-align:center;line-height:26px}
        .pay .tip{margin-top:10px;padding:10px 12px;background:#f3f4f6;border-radius:10px;font-size:14px}
    </style>

    <div class="pay">
    @if ($errors->has('payment'))
        <div class="tip" style="background:#fee2e2;color:#b91c1c;margin:0 0 12px">{{ $errors->first('payment') }}</div>
    @endif
    @if ($state === 'pending')
        <span class="st">Menunggu pembayaran</span>
        <div class="tot">{{ $rp($payment->total_amount) }}</div>
        <div class="muted">
            {{ $channelLabel }}, termasuk biaya layanan {{ $rp($payment->fee_customer) }}
            @if ($payment->expired_at)
                <br>Bayar sebelum {{ $batas }} WIB &middot; sisa <strong id="pay-left">--:--</strong>
            @endif
        </div>

        @if ($payment->qr_url)
            <div class="qrbox"><img src="{{ $payment->qr_url }}" alt="Kode QR pembayaran" width="240" height="240"></div>
            <a class="btn p" href="{{ route('portal.payments.qr', $payment->id) }}" download>Simpan gambar QR</a>
        @elseif ($payment->pay_code)
            <div class="muted" style="margin-top:14px">{{ $isVa ? 'Nomor Virtual Account' : 'Kode pembayaran minimarket' }}</div>
            <div class="code">{{ $payment->pay_code }}</div>
            <button type="button" class="btn p" data-copy="{{ $payment->pay_code }}">{{ $isVa ? 'Salin nomor' : 'Salin kode' }}</button>
        @endif

        @if ($payment->checkout_url)
            <a class="btn" href="{{ $payment->checkout_url }}" target="_blank" rel="noopener">Buka halaman pembayaran</a>
        @endif

        <div id="pay-live"
            data-url="{{ route('portal.payments.status', $payment->id) }}"
            data-expires="{{ $payment->expired_at ? $payment->expired_at->getTimestamp() : 0 }}"
            data-now="{{ now()->getTimestamp() }}">
            <button type="button" class="btn" id="pay-check">Saya sudah bayar</button>
            <p class="muted" id="pay-msg" role="status" style="margin:8px 0 0">Halaman ini berubah sendiri setelah pembayaran diterima.</p>
        </div>

        <div class="tuto">
            @if ($payment->qr_url)
                <h3>Cara bayar</h3>
                <ol>
                    <li>Tekan tombol <strong>Simpan gambar QR</strong> di atas.</li>
                    <li>Buka aplikasi pembayaran Anda, misalnya GoPay, DANA, OVO, ShopeePay, atau m-banking.</li>
                    <li>Pilih menu <strong>Bayar / Scan</strong>, lalu tekan ikon <strong>gambar / galeri</strong> di pojok layar.</li>
                    <li>Pilih gambar QR yang tadi disimpan, cek jumlahnya <strong>{{ $rp($payment->total_amount) }}</strong>, lalu tekan bayar.</li>
                </ol>
                <div class="tip">Tombol tidak berhasil? Tekan lama gambar QR di atas, lalu pilih <strong>Simpan gambar</strong> (di iPhone: <strong>Simpan ke Foto</strong>).</div>
            @elseif ($isVa)
                <h3>Cara bayar</h3>
                <ol>
                    <li>Tekan tombol <strong>Salin nomor</strong> di atas.</li>
                    <li>Buka m-banking, internet banking, atau ATM, lalu pilih <strong>Transfer</strong> &gt; <strong>Virtual Account</strong>.</li>
                    <li>Tempel nomornya, cek jumlahnya <strong>{{ $rp($payment->total_amount) }}</strong>, lalu bayar.</li>
                </ol>
            @elseif ($payment->pay_code)
                <h3>Cara bayar</h3>
                <ol>
                    <li>Datang ke kasir minimarket.</li>
                    <li>Sebutkan kode pembayaran di atas.</li>
                    <li>Bayar <strong>{{ $rp($payment->total_amount) }}</strong> dan simpan struknya.</li>
                </ol>
            @endif
        </div>

        <div style="display:flex;gap:10px;margin-top:18px">
            <form method="POST" action="{{ route('portal.payments.cancel', $payment->id) }}" style="flex:1;margin:0"
                onsubmit="return confirm('Ganti metode? Kode atau QR ini tidak bisa dipakai lagi. Jika Anda sudah membayar, jangan dilanjutkan.');">
                @csrf
                <input type="hidden" name="next" value="change">
                <button type="submit" class="btn">Ganti metode</button>
            </form>
            <form method="POST" action="{{ route('portal.payments.cancel', $payment->id) }}" style="flex:1;margin:0"
                onsubmit="return confirm('Batalkan pembayaran ini? Kode atau QR ini tidak bisa dipakai lagi. Jika Anda sudah membayar, jangan dibatalkan.');">
                @csrf
                <input type="hidden" name="next" value="cancel">
                <button type="submit" class="btn" style="color:#b91c1c;border-color:#fca5a5">Batalkan</button>
            </form>
        </div>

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
                if (manual) { btn.disabled = true; msg.textContent = 'Sedang memeriksa...'; }
                fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                    .then(function (d) {
                        if (d.status !== 'pending') { location.reload(); return; }
                        if (manual) msg.textContent = 'Belum terdeteksi. Tunggu 1 menit setelah membayar, lalu tekan lagi.';
                    })
                    .catch(function () { if (manual) msg.textContent = 'Gagal memeriksa. Cek sinyal internet Anda, lalu coba lagi.'; })
                    .finally(function () { busy = false; if (manual) btn.disabled = false; });
            }

            function tick() {
                if (!out || !exp) return;
                var s = Math.max(0, Math.floor((exp - (Date.now() + off)) / 1000));
                var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60;
                out.textContent = (h ? h + ':' : '') + String(m).padStart(2, '0') + ':' + String(x).padStart(2, '0');
                if (s === 0 && !expiredChecked) { expiredChecked = true; check(false); }
            }

            document.querySelectorAll('[data-copy]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var t = b.dataset.copy, old = b.textContent;
                    function ok() { b.textContent = 'Tersalin'; setTimeout(function () { b.textContent = old; }, 2000); }
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(t).then(ok, function () {});
                    } else {
                        var a = document.createElement('textarea');
                        a.value = t; document.body.appendChild(a); a.select();
                        try { document.execCommand('copy'); ok(); } catch (e) {}
                        document.body.removeChild(a);
                    }
                });
            });

            btn.addEventListener('click', function () { check(true); });
            setInterval(function () { if (!document.hidden) check(false); }, 5000);
            setInterval(tick, 1000);
            tick();
        })();
        </script>

    @elseif ($state === 'paid')
        <span class="st ok">Pembayaran diterima</span>
        <div class="tot">{{ $rp($payment->amount) }}</div>
        <p class="muted">Terima kasih. Pembayaran sudah dicatat, tidak ada yang perlu Anda lakukan lagi.</p>
        @if ($payment->receipt_id)
            <a class="btn p" href="{{ route('portal.receipts.show', $payment->receipt_id) }}">Lihat nota</a>
        @endif
        @if ($proofUrl)
            <a class="btn" href="{{ $proofUrl }}" target="_blank" rel="noopener">Kirim bukti ke admin wilayah</a>
        @endif

    @elseif ($state === 'expired')
        <span class="st bad">Waktu pembayaran habis</span>
        <div class="tot">{{ $rp($payment->total_amount) }}</div>
        <p class="muted">Belum bayar? Buat pembayaran baru. Sudah terlanjur bayar? Tidak perlu bayar lagi, uang Anda tetap dicatat otomatis.</p>
        <a class="btn p" href="{{ route('portal.pay') }}">Buat pembayaran baru</a>

    @elseif ($state === 'refund_flagged')
        <span class="st bad">Sedang diperiksa admin</span>
        <p class="muted">Anda tidak perlu membayar lagi. Hubungi admin wilayah bila ingin bertanya.</p>

    @else
        <span class="st bad">Pembayaran gagal</span>
        <p class="muted">Pembayaran ini tidak bisa diselesaikan. Silakan coba lagi.</p>
        <a class="btn p" href="{{ route('portal.pay') }}">Buat pembayaran baru</a>
    @endif
    </div>
@endsection
