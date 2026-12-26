@extends('portal.layout')

@section('title', 'Nota')

@section('content')
    @push('head')
        <style>
            .rc-top{margin:0 0 12px;padding:18px;border-radius:20px;background:linear-gradient(160deg,#16a34a,#22c55e);color:#fff;text-align:center}
            .rc-top.void{background:linear-gradient(160deg,#dc2626,#f87171)}
            .rc-top small{display:block;font-size:12px;letter-spacing:.1em;text-transform:uppercase;opacity:.9}
            .rc-top strong{display:block;margin:4px 0;font-size:30px;font-weight:800}
            .rc-top strong.void{text-decoration:line-through}
            .rc-badge{display:inline-block;padding:3px 12px;border-radius:99px;background:rgba(255,255,255,.25);font-size:12px;font-weight:700}
            .rc-top em{display:block;margin-top:8px;font-size:13px;font-style:normal;opacity:.95}
            .rc-box{margin:0 0 12px;padding:4px 14px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
            .rc-box h3{margin:12px 0 4px;font-size:13px;color:var(--ui-muted);font-weight:700;text-transform:uppercase;letter-spacing:.06em}
            .rc-row{display:flex;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid var(--ui-line);font-size:14px}
            .rc-row:last-child{border-bottom:0}
            .rc-row span{color:var(--ui-muted)}
            .rc-row b{text-align:right;word-break:break-word}
            .rc-row small{display:block;color:var(--ui-muted);font-weight:400;font-size:12px}
            .rc-plus{color:#16a34a}
            .rc-minus{color:#dc2626}
            .rc-void{margin:0 0 12px;padding:10px 12px;border:1px solid var(--ui-danger-line,#fecaca);border-radius:12px;background:var(--ui-danger-bg,#fee2e2);color:var(--ui-danger,#991b1b);font-size:13px}
            .rc-raw{margin:0 0 12px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
            .rc-raw summary{padding:12px 14px;font-size:14px;font-weight:600;cursor:pointer}
            .rc-raw .pt-pre{padding:0 14px 14px;font-size:13px}
            .rc-act{display:flex;flex-direction:column;gap:10px;margin:0 0 8px}
            .rc-act .pt-btn{text-align:center}
            .rc-back{padding:11px 18px;border:1px solid var(--ui-line-strong);border-radius:10px;color:var(--ui-text);font-size:15px;font-weight:600;text-align:center;text-decoration:none}
        </style>
    @endpush

    @php
        $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
        $dt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '-';
        $snap = (array) $receipt->receipt_snapshot;
        $void = $receipt->status === 'void';
        $allocations = (array) ($snap['allocations'] ?? []);
        $credit = (int) ($snap['credit_added'] ?? 0);
        $kindLabel = match ($receipt->kind) {
            'installation' => 'Nota pemasangan',
            'deposit' => 'Setoran titip saldo',
            default => 'Pembayaran',
        };
        $methodLabel = match ($receipt->method) {
            'cash' => 'Tunai',
            'qris' => 'QRIS',
            'minimarket' => 'Minimarket',
            'va' => 'Virtual Account',
            default => 'Transfer bank',
        };
    @endphp

    <section @class(['rc-top', 'void' => $void])>
        <small>{{ $kindLabel }}</small>
        <strong @class(['void' => $void])>{{ $rp($receipt->amount) }}</strong>
        <span class="rc-badge">{{ $void ? 'Dibatalkan' : 'Diterima' }}</span>
        <em>NOTA-{{ str_pad((string) $receipt->id, 8, '0', STR_PAD_LEFT) }} &middot; {{ $dt($receipt->paid_on) }}</em>
    </section>

    @if ($void)
        <div class="rc-void">Nota ini dibatalkan dan tidak dihitung sebagai pembayaran.</div>
    @endif

    <section class="rc-box">
        <div class="rc-row"><span>Pelanggan</span><b>{{ $customer->name }}<small>{{ $customer->code }}</small></b></div>
        <div class="rc-row"><span>Metode</span><b>{{ $methodLabel }}</b></div>
        @if (filled($receipt->reference))
            <div class="rc-row"><span>Referensi</span><b>{{ $receipt->reference }}</b></div>
        @endif
        @if (filled($receipt->recorded_by_name))
            <div class="rc-row"><span>Dicatat oleh</span><b>{{ $receipt->recorded_by_name }}</b></div>
        @endif
    </section>

    @if (! $void && ($allocations !== [] || $credit > 0))
        <section class="rc-box">
            <h3>Rincian</h3>
            @foreach ($allocations as $al)
                <div class="rc-row">
                    <span>{{ $al['number'] ?? 'Invoice' }}
                        @if (! empty($al['period_start']) && ! empty($al['period_end']))
                            <small>{{ $dt($al['period_start']) }} - {{ $dt($al['period_end']) }}</small>
                        @endif
                    </span>
                    <b class="rc-minus">&minus; {{ $rp($al['allocated'] ?? 0) }}
                        <small>{{ (int) ($al['remaining'] ?? 0) === 0 ? 'Lunas' : 'Sisa '.$rp($al['remaining']) }}</small>
                    </b>
                </div>
            @endforeach
            @if ($credit > 0)
                <div class="rc-row"><span>Titip saldo masuk</span><b class="rc-plus">+ {{ $rp($credit) }}</b></div>
            @endif
        </section>

        @if (array_key_exists('outstanding', $snap) || array_key_exists('credit_balance', $snap))
            <section class="rc-box">
                @if (array_key_exists('outstanding', $snap))
                    <div class="rc-row"><span>Sisa tagihan</span><b>{{ $rp($snap['outstanding']) }}</b></div>
                @endif
                @if (array_key_exists('credit_balance', $snap))
                    <div class="rc-row"><span>Saldo titip setelah nota</span><b>{{ $rp($snap['credit_balance']) }}</b></div>
                @endif
            </section>
        @endif
    @endif

    <details class="rc-raw">
        <summary>Lihat teks nota</summary>
        <pre class="pt-pre">{{ $text }}</pre>
    </details>

    <div class="rc-act">
        @if ($proofUrl)
            <a class="pt-btn" href="{{ $proofUrl }}" target="_blank" rel="noopener">Kirim bukti ke admin wilayah</a>
        @endif
        <a class="rc-back" href="{{ route('portal.history') }}">Kembali ke riwayat</a>
    </div>
@endsection
