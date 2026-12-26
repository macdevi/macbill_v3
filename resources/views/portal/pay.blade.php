@extends('portal.layout')

@section('title', 'Bayar')

@php
    $brands = [
        'QRIS' => ['#d62027', 'QRIS', 'qris'],
        'QRIS2' => ['#d62027', 'QRIS', 'qris'],
        'ALFAMART' => ['#e30613', 'ALFA', 'alfamart'],
        'INDOMARET' => ['#0054a6', 'INDO', 'indomaret'],
        'BCA_VA' => ['#0060af', 'BCA', 'bca'],
        'BNI_VA' => ['#f26f21', 'BNI', 'bni'],
        'BRI_VA' => ['#00529c', 'BRI', 'bri'],
    ];
    $selected = old('channel', array_key_first($channels));
    if (! array_key_exists($selected, $channels)) {
        $selected = array_key_first($channels);
    }
    $initialAmount = old('amount', $outstanding > 0 ? number_format($outstanding, 0, ',', '.') : '');
    $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
    $feeLabel = function (array $c): string {
        if (! array_key_exists('fee_percent', $c) && ! array_key_exists('fee_flat', $c)) {
            return 'Biaya admin ditampilkan sebelum bayar';
        }
        $p = (float) ($c['fee_percent'] ?? 0);
        $f = (int) ($c['fee_flat'] ?? 0);
        $parts = [];
        if ($p > 0) {
            $parts[] = rtrim(rtrim(number_format($p, 2, ',', ''), '0'), ',').'%';
        }
        if ($f > 0) {
            $parts[] = 'Rp'.number_format($f, 0, ',', '.');
        }

        return $parts ? 'Biaya admin '.implode(' + ', $parts) : 'Tanpa biaya admin';
    };
@endphp

@push('head')
<style>
    .py-top{display:flex;justify-content:space-between;align-items:flex-end;gap:12px;margin:4px 0 16px}
    .py-top .py-lbl{font-size:13px;color:var(--ui-muted)}
    .py-top .py-big{font-size:32px;font-weight:800;line-height:1.1}
    .py-saldo{font-size:12px;padding:5px 10px;border-radius:99px;background:rgba(124,58,237,.1);color:#6d28d9;white-space:nowrap}
    .py-money{position:relative}
    .py-money b{position:absolute;left:14px;top:50%;transform:translateY(-50%);font-size:16px;color:var(--ui-muted)}
    .py-money .pt-field{padding-left:46px;font-size:22px;font-weight:800}
    .py-chip{margin-top:8px;padding:6px 12px;border:1px solid var(--ui-line-strong);border-radius:99px;background:none;color:var(--ui-text);font:inherit;font-size:13px;cursor:pointer}
    .py-hint{margin:8px 0 0;font-size:13px;line-height:1.5}
    .py-sec{margin:20px 0 8px;font-size:14px;font-weight:700}
    .py-ch{display:block;position:relative;margin-bottom:8px;cursor:pointer}
    .py-ch input{position:absolute;opacity:0;pointer-events:none}
    .py-card{display:flex;align-items:center;gap:12px;padding:12px;border:2px solid var(--ui-line);border-radius:14px;background:var(--ui-surface);transition:border-color .12s,background .12s}
    .py-ch input:checked + .py-card{border-color:#7c3aed;background:rgba(124,58,237,.06)}
    .py-ch input:focus-visible + .py-card{outline:3px solid rgba(124,58,237,.35)}
    .py-logo{flex:none;display:flex;align-items:center;justify-content:center;width:64px;height:38px;border-radius:8px;background:#fff;border:1px solid #e5e7eb;overflow:hidden}
    .py-logo img{max-width:54px;max-height:26px;object-fit:contain}
    .py-logo i{display:flex;align-items:center;justify-content:center;width:100%;height:100%;color:#fff;font-style:normal;font-size:11px;font-weight:800}
    .py-name{flex:1;min-width:0;font-weight:600;font-size:15px}
    .py-name small{display:block;margin-top:2px;font-weight:400;font-size:12px;color:var(--ui-muted)}
    .py-tick{flex:none;width:22px;height:22px;border-radius:50%;border:2px solid var(--ui-line-strong);position:relative}
    .py-ch input:checked + .py-card .py-tick{border-color:#7c3aed;background:#7c3aed}
    .py-ch input:checked + .py-card .py-tick:after{content:"";position:absolute;left:6px;top:2px;width:5px;height:10px;border:solid #fff;border-width:0 2px 2px 0;transform:rotate(45deg)}
    .py-total{margin-top:14px;padding:12px 14px;border-radius:12px;background:rgba(124,58,237,.08);font-size:14px;text-align:center}
    .py-total.bad{background:rgba(220,38,38,.1);color:#b91c1c}
    .py-total[hidden]{display:none}
    .py-go{width:100%;margin-top:14px;text-align:center;font-size:17px;padding:14px}
    .py-more{margin-top:16px;font-size:14px}
    .py-more summary{cursor:pointer;color:var(--ui-muted)}
</style>
@endpush

@section('content')
    @if ($pending)
        <div class="pt-alert">
            Anda masih punya pembayaran yang menunggu.
            <a href="{{ route('portal.payments.show', $pending->id) }}">Lihat pembayaran</a>
        </div>
    @endif

    @if (session('pay_notice'))
        <div class="pt-alert">{{ session('pay_notice') }}</div>
    @endif

    <section class="pt-card">
        <div class="py-top">
            <div>
                <div class="py-lbl">Sisa tagihan</div>
                <div class="py-big">{{ $rp($outstanding) }}</div>
            </div>
            <span class="py-saldo">Saldo titip {{ $rp($balance) }}</span>
        </div>

        <form method="POST" action="{{ route('portal.pay.store') }}">
            @csrf

            <label class="pt-label" for="amount">Mau bayar berapa?</label>
            <div class="py-money">
                <b>Rp</b>
                <input class="pt-field" id="amount" name="amount" inputmode="numeric" autocomplete="off" value="{{ $initialAmount }}" required>
            </div>
            @if ($outstanding > 0)
                <button type="button" class="py-chip" id="py-all" data-v="{{ $outstanding }}">Bayar semua sisa tagihan</button>
                <p class="pt-muted py-hint">Kelebihan otomatis jadi saldo titip dan dipakai untuk tagihan berikutnya.</p>
            @else
                <p class="pt-muted py-hint">Tidak ada tagihan. Pembayaran Anda masuk sebagai saldo titip dan dipakai otomatis untuk tagihan berikutnya.</p>
            @endif

            @if ($open->isNotEmpty())
                <details class="py-more">
                    <summary>Pilih tagihan tertentu (opsional)</summary>
                    <select class="pt-field" id="priority_id" name="priority_id" style="margin-top:8px">
                        <option value="">Otomatis, dari yang terlama</option>
                        @foreach ($open as $invoice)
                            <option value="{{ $invoice->id }}" @selected((string) old('priority_id') === (string) $invoice->id)>
                                {{ $invoice->number }} - sisa {{ $rp($invoice->remaining) }}
                            </option>
                        @endforeach
                    </select>
                </details>
            @endif

            <div class="py-sec">Bayar lewat</div>
            @foreach ($channels as $code => $channel)
                @php
                    $brand = $brands[$code] ?? ['#64748b', strtoupper(substr((string) $code, 0, 4)), null];
                    $logo = $brand[2] && file_exists(public_path('images/pay/'.$brand[2].'.svg')) ? $brand[2] : null;
                @endphp
                <label class="py-ch">
                    <input type="radio" name="channel" value="{{ $code }}"
                        data-min="{{ (int) $channel['min'] }}" data-max="{{ (int) $channel['max'] }}"
                        @if (array_key_exists('fee_percent', $channel) || array_key_exists('fee_flat', $channel))
                            data-percent="{{ (float) ($channel['fee_percent'] ?? 0) }}" data-flat="{{ (int) ($channel['fee_flat'] ?? 0) }}"
                        @endif
                        @checked($code === $selected)>
                    <span class="py-card">
                        <span class="py-logo">
                            @if ($logo)
                                <img src="{{ asset('images/pay/'.$logo.'.svg') }}" alt="{{ $channel['label'] }}" loading="lazy">
                            @else
                                <i style="background:{{ $brand[0] }}">{{ $brand[1] }}</i>
                            @endif
                        </span>
                        <span class="py-name">{{ $channel['label'] }}<small>{{ $feeLabel($channel) }}</small></span>
                        <span class="py-tick"></span>
                    </span>
                </label>
            @endforeach

            <div class="py-total" id="py-total" hidden role="status"></div>

            <button type="submit" class="pt-btn py-go">Lanjut bayar</button>
        </form>
    </section>

    <script>
        (function () {
            var amount = document.getElementById('amount');
            var box = document.getElementById('py-total');
            var all = document.getElementById('py-all');

            function rp(n) { return 'Rp' + String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
            function fmt(d) { return d === '' ? '' : d.replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }

            function update() {
                var a = parseInt(amount.value.replace(/\D+/g, ''), 10) || 0;
                var c = document.querySelector('input[name=channel]:checked');
                if (!c || !a) { box.hidden = true; return; }

                var min = +c.dataset.min, max = +c.dataset.max;
                if (a < min || a > max) {
                    box.className = 'py-total bad';
                    box.textContent = a < min ? 'Minimal ' + rp(min) + ' untuk metode ini.' : 'Maksimal ' + rp(max) + ' untuk metode ini.';
                    box.hidden = false;
                    return;
                }
                if (c.dataset.percent === undefined) { box.hidden = true; return; }

                var p = parseFloat(c.dataset.percent) || 0, f = parseInt(c.dataset.flat, 10) || 0;
                var fee = Math.max(Math.ceil((a + f) / (1 - p / 100)) - a, 0);
                box.className = 'py-total';
                box.innerHTML = 'Biaya admin <b>' + rp(fee) + '</b> &middot; Total bayar <b>' + rp(a + fee) + '</b>';
                box.hidden = false;
            }

            amount.addEventListener('input', function () {
                amount.value = fmt(amount.value.replace(/\D+/g, ''));
                update();
            });
            document.querySelectorAll('input[name=channel]').forEach(function (r) { r.addEventListener('change', update); });
            if (all) all.addEventListener('click', function () { amount.value = fmt(String(all.dataset.v)); update(); });
            update();
        })();
    </script>
@endsection
