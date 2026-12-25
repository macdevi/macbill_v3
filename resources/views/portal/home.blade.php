@extends('portal.layout')

@section('title', 'Ringkasan')

@section('content')
    @push('head')
        <style>
            .hm-head{margin:0 0 -48px;padding:22px 20px 68px;border-radius:20px;background:linear-gradient(160deg,#7c3aed,#ec4899);color:#fff}
            .hm-head small{opacity:.85;font-size:13px}
            .hm-head h2{margin:2px 0 4px;font-size:21px}
            .hm-bal{position:relative;margin:0 12px 18px;padding:18px;border:1px solid var(--ui-line);border-radius:20px;background:var(--ui-surface);box-shadow:0 10px 30px rgba(124,58,237,.18)}
            .hm-bal small{color:var(--ui-muted);font-size:13px}
            .hm-bal h1{margin:4px 0 10px;font-size:32px}
            .hm-bar{height:8px;overflow:hidden;border-radius:9px;background:var(--ui-line)}
            .hm-bar i{display:block;height:100%;background:linear-gradient(90deg,#7c3aed,#ec4899)}
            .hm-due{display:block;margin-top:8px;font-size:13px;color:var(--ui-muted)}
            .hm-due.late{color:var(--ui-danger)}
            .hm-q{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin:0 0 20px}
            .hm-q a{display:block;text-align:center;font-size:12px;font-weight:600;color:var(--ui-text);text-decoration:none}
            .hm-q i{display:grid;place-items:center;width:54px;height:54px;margin:0 auto 6px;border:1px solid var(--ui-line);border-radius:18px;background:var(--ui-surface);font-style:normal;font-size:22px}
            .hm-q a.off{opacity:.4;pointer-events:none}
            .hm-sec{display:flex;justify-content:space-between;margin:0 0 8px;font-weight:700}
            .hm-sec a{font-size:13px;font-weight:400;color:#7c3aed;text-decoration:none}
            .hm-tx{display:flex;align-items:center;gap:12px;margin:0 0 8px;padding:12px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface);color:var(--ui-text);text-decoration:none}
            .hm-tx .ic{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:rgba(124,58,237,.14)}
            .hm-tx .nm{flex:1}
            .hm-tx small{display:block;color:var(--ui-muted)}
            .hm-info{margin:16px 0 0;padding:16px;border-radius:18px;background:#241a3a;color:#fff}
            .hm-info small{opacity:.7}
        </style>
    @endpush

    <section class="hm-head">
        <small>Halo,</small>
        <h2>{{ $customer->name }}</h2>
        <small>{{ $customer->code }} &middot; Paket {{ $packageName }}</small>
    </section>

    <section class="hm-bal">
        @if ($openCount > 0)
            <small>Sisa tagihan ({{ $openCount }} invoice)</small>
            <h1>Rp{{ number_format($outstanding, 0, ',', '.') }}</h1>
            <div class="hm-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $paidPercent }}"><i style="width:{{ $paidPercent }}%"></i></div>
            <span class="hm-due @if ($dueDays !== null && $dueDays < 0) late @endif">
                @if ($nextDue)
                    Jatuh tempo {{ $nextDue->format('d/m/Y') }}
                    @if ($dueDays !== null)
                        &middot;
                        @if ($dueDays < 0)
                            terlambat {{ abs($dueDays) }} hari
                        @elseif ($dueDays === 0)
                            hari ini
                        @else
                            sisa {{ $dueDays }} hari
                        @endif
                    @endif
                @endif
            </span>
        @else
            <small>Sisa tagihan</small>
            <h1>Rp0</h1>
            <span class="hm-due">Semua tagihan sudah lunas. Terima kasih!</span>
        @endif
        <span class="hm-due">Saldo titip Rp{{ number_format($balance, 0, ',', '.') }}</span>
    </section>

    <nav class="hm-q" aria-label="Aksi cepat">
        <a href="{{ route('portal.pay') }}"><i>💳</i>Bayar</a>
        <a href="{{ route('portal.invoices') }}"><i>🧾</i>Tagihan</a>
        <a href="{{ route('portal.history') }}"><i>🕘</i>Riwayat</a>
        @if ($helpUrl)
            <a href="{{ $helpUrl }}" target="_blank" rel="noopener"><i>💬</i>Bantuan</a>
        @else
            <a class="off" href="#" aria-disabled="true"><i>💬</i>Bantuan</a>
        @endif
    </nav>

    <div class="hm-sec">
        <span>Transaksi terakhir</span>
        <a href="{{ route('portal.history') }}">Lihat semua</a>
    </div>

    @forelse ($recent as $receipt)
        <a class="hm-tx" href="{{ route('portal.receipts.show', $receipt->id) }}">
            <span class="ic">{{ match ($receipt->method) { 'qris' => '▦', 'va' => '🏦', 'minimarket' => '🏪', default => '💵' } }}</span>
            <span class="nm">
                {{ match ($receipt->method) { 'cash' => 'Tunai', 'qris' => 'QRIS', 'minimarket' => 'Minimarket', 'va' => 'Virtual Account', default => 'Transfer bank' } }}
                <small>{{ $receipt->paid_on->format('d/m/Y') }}</small>
            </span>
            <b>Rp{{ number_format((int) $receipt->amount, 0, ',', '.') }}</b>
        </a>
    @empty
        <p class="pt-muted">Belum ada pembayaran.</p>
    @endforelse

    <section class="hm-info">
        <small>Info layanan</small>
        <p>Layanan internet Anda aktif.</p>
    </section>
@endsection
