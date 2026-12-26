@extends('portal.layout')

@section('title', 'Bayar')

@php
    $brands = [
        'QRIS' => ['#d62027', 'QRIS'],
        'ALFAMART' => ['#e30613', 'ALFA'],
        'INDOMARET' => ['#0054a6', 'INDO'],
        'BCA_VA' => ['#0060af', 'BCA'],
        'BNI_VA' => ['#f26f21', 'BNI'],
        'BRI_VA' => ['#00529c', 'BRI'],
    ];
    $selected = old('channel', array_key_first($channels));
    if (! array_key_exists($selected, $channels)) {
        $selected = array_key_first($channels);
    }
    $initialAmount = old('amount', $outstanding > 0 ? number_format($outstanding, 0, ',', '.') : '');
@endphp

@push('head')
<style>
    .py-sum{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:12px 0 4px}
    .py-sum div{padding:12px 14px;border:1px solid var(--ui-line);border-radius:12px;background:var(--ui-bg)}
    .py-sum span{display:block;font-size:12px;color:var(--ui-muted)}
    .py-sum strong{display:block;margin-top:4px;font-size:18px}
    .py-money{position:relative}
    .py-money b{position:absolute;left:14px;top:50%;transform:translateY(-50%);font-size:15px;color:var(--ui-muted)}
    .py-money .pt-field{padding-left:44px;font-size:18px;font-weight:700}
    .py-hint{margin:8px 0 0;font-size:13px;line-height:1.5}
    .py-dd{position:relative}
    .py-dd-btn{display:flex;align-items:center;gap:12px;width:100%;padding:11px 14px;border:1px solid var(--ui-line-strong);border-radius:10px;background:var(--ui-input);color:var(--ui-text);font:inherit;font-size:15px;text-align:left;cursor:pointer}
    .py-dd-btn .py-name{flex:1;min-width:0}
    .py-dd-btn .py-name small,.py-opt .py-name small{display:block;font-size:12px;color:var(--ui-muted)}
    .py-caret{flex:none;width:18px;height:18px;stroke:var(--ui-muted);stroke-width:2;fill:none;stroke-linecap:round;stroke-linejoin:round;transition:transform .15s}
    .py-dd.open .py-caret{transform:rotate(180deg)}
    .py-list{position:absolute;z-index:20;left:0;right:0;top:calc(100% + 6px);max-height:320px;overflow-y:auto;margin:0;padding:6px;list-style:none;border:1px solid var(--ui-line-strong);border-radius:12px;background:var(--ui-surface);box-shadow:0 10px 28px rgba(36,26,58,.18)}
    .py-list[hidden]{display:none}
    .py-opt{display:flex;align-items:center;gap:12px;width:100%;padding:10px;border:0;border-radius:8px;background:none;color:var(--ui-text);font:inherit;font-size:15px;text-align:left;cursor:pointer}
    .py-opt:hover,.py-opt.on{background:rgba(124,58,237,.09)}
    .py-opt .py-name{flex:1;min-width:0}
    .py-ico{flex:none;display:inline-flex;align-items:center;justify-content:center;width:46px;height:30px;border-radius:7px;color:#fff;font-size:11px;font-weight:800;letter-spacing:.3px}
    .py-go{width:100%;margin-top:18px;text-align:center;font-size:16px}
</style>
@endpush

@section('content')
    @if ($pending)
        <div class="pt-alert">
            Anda masih punya pembayaran yang menunggu.
            <a href="{{ route('portal.payments.show', $pending->id) }}">Lihat pembayaran</a>
        </div>
    @endif

    <section class="pt-card">
        <h2>Bayar</h2>

        <div class="py-sum">
            <div><span>Sisa tagihan</span><strong>Rp{{ number_format($outstanding, 0, ',', '.') }}</strong></div>
            <div><span>Saldo titip</span><strong>Rp{{ number_format($balance, 0, ',', '.') }}</strong></div>
        </div>

        <form method="POST" action="{{ route('portal.pay.store') }}">
            @csrf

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

            <label class="pt-label" for="amount">Nominal</label>
            <div class="py-money">
                <b>Rp</b>
                <input class="pt-field" id="amount" name="amount" inputmode="numeric" autocomplete="off" value="{{ $initialAmount }}" required>
            </div>
            <p class="pt-muted py-hint">
                @if ($outstanding > 0)
                    Kelebihan dari tagihan otomatis masuk sebagai saldo titip dan dipakai untuk tagihan berikutnya.
                @else
                    Tidak ada tagihan terbuka. Pembayaran Anda masuk sebagai saldo titip dan dipakai otomatis untuk tagihan berikutnya.
                @endif
            </p>

            <label class="pt-label" id="ch-label">Metode pembayaran</label>
            <div class="py-dd" id="ch-dd">
                <input type="hidden" name="channel" id="ch-input" value="{{ $selected }}">
                <button type="button" class="py-dd-btn" id="ch-btn" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="ch-label ch-btn"></button>
                <ul class="py-list" id="ch-list" role="listbox" hidden>
                    @foreach ($channels as $code => $channel)
                        @php
                            $brand = $brands[$code] ?? ['#64748b', strtoupper(substr((string) $code, 0, 4))];
                        @endphp
                        <li role="none">
                            <button type="button" class="py-opt {{ $code === $selected ? 'on' : '' }}" role="option" data-code="{{ $code }}" aria-selected="{{ $code === $selected ? 'true' : 'false' }}">
                                <span class="py-ico" style="background:{{ $brand[0] }}">{{ $brand[1] }}</span>
                                <span class="py-name">
                                    {{ $channel['label'] }}
                                    <small>Rp{{ number_format((int) $channel['min'], 0, ',', '.') }} - Rp{{ number_format((int) $channel['max'], 0, ',', '.') }}</small>
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
            <p class="pt-muted py-hint">Biaya layanan pembayaran ditambahkan oleh gateway dan ditampilkan sebelum Anda membayar.</p>

            <button type="submit" class="pt-btn py-go">Bayar</button>
        </form>
    </section>

    <script>
        (function () {
            var dd = document.getElementById('ch-dd');
            var btn = document.getElementById('ch-btn');
            var list = document.getElementById('ch-list');
            var input = document.getElementById('ch-input');
            var amount = document.getElementById('amount');
            var caret = '<svg class="py-caret" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';

            function show(opt) {
                btn.innerHTML = opt.innerHTML + caret;
                list.querySelectorAll('.py-opt').forEach(function (o) {
                    var on = o === opt;
                    o.classList.toggle('on', on);
                    o.setAttribute('aria-selected', on ? 'true' : 'false');
                });
            }
            function close() {
                list.hidden = true;
                dd.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }
            function open() {
                list.hidden = false;
                dd.classList.add('open');
                btn.setAttribute('aria-expanded', 'true');
            }

            var current = list.querySelector('.py-opt[data-code="' + input.value + '"]') || list.querySelector('.py-opt');
            if (current) show(current);

            btn.addEventListener('click', function () { list.hidden ? open() : close(); });
            list.addEventListener('click', function (e) {
                var opt = e.target.closest('.py-opt');
                if (!opt) return;
                input.value = opt.getAttribute('data-code');
                show(opt);
                close();
            });
            document.addEventListener('click', function (e) { if (!dd.contains(e.target)) close(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

            amount.addEventListener('input', function () {
                var d = amount.value.replace(/\D+/g, '');
                amount.value = d === '' ? '' : d.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            });
        })();
    </script>
@endsection
