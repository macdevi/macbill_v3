@extends('portal.layout')

@section('title', 'Ringkasan')

@section('content')
    @push('head')
        <style>
            .hm-head{margin:0 0 14px;padding:18px 20px;border-radius:20px;background:linear-gradient(160deg,#7c3aed,#ec4899);color:#fff}
            .hm-head small{display:block;opacity:.85;font-size:13px}
            .hm-head h2{margin:2px 0 4px;font-size:20px}
            .hm-pkg{position:relative;overflow:hidden;display:flex;align-items:center;gap:14px;margin-top:14px;padding:14px 16px;border:1px solid rgba(255,255,255,.35);border-radius:18px;background:rgba(255,255,255,.2);box-shadow:0 8px 20px rgba(0,0,0,.14)}
            .hm-pkg::after{content:"";position:absolute;top:-26px;right:-26px;width:96px;height:96px;border-radius:50%;background:rgba(255,255,255,.18)}
            .hm-pkg-ic{display:grid;place-items:center;flex:none;width:48px;height:48px;border-radius:14px;background:#fff;box-shadow:0 4px 10px rgba(0,0,0,.15)}
            .hm-pkg-ic svg{width:26px;height:26px;fill:none;stroke:#7c3aed;stroke-width:2;stroke-linecap:round}
            .hm-pkg small{display:block;font-size:11px;letter-spacing:.12em;text-transform:uppercase;opacity:.9}
            .hm-pkg strong{display:block;font-size:26px;line-height:1.1;font-weight:800;text-shadow:0 1px 2px rgba(0,0,0,.15)}
            .hm-cards{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 20px}
            .hm-card{padding:14px;border:1px solid var(--ui-line);border-left:4px solid var(--a);border-radius:16px;background:var(--ui-surface)}
            .hm-card.wide{grid-column:1/-1}
            .hm-card small{display:block;color:var(--ui-muted);font-size:12px}
            .hm-card strong{display:block;margin:2px 0;font-size:20px}
            .hm-card .hm-disc{display:inline-block;margin-top:6px;text-align:left}
            .hm-stats{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:0 0 14px}
            .hm-stat{padding:14px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
            .hm-stat small{display:block;color:var(--ui-muted);font-size:12px}
            .hm-stat b{display:flex;align-items:center;gap:7px;margin:4px 0 2px;font-size:14px}
            .hm-dot{width:10px;height:10px;border-radius:50%;background:currentColor}
            .tone-ok{color:#16a34a}
            .tone-bad{color:#dc2626}
            .tone-muted{color:var(--ui-muted)}
            .hm-month{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 14px;padding:14px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
            .hm-month small{display:block;color:var(--ui-muted);font-size:12px}
            .hm-month strong{font-size:20px}
            .hm-disc{padding:6px 10px;border-radius:12px;background:#dcfce7;color:#166534;font-size:13px;font-weight:700;text-align:right}
            .hm-disc small{color:#166534;font-weight:400}
            .hm-bill{margin:0 0 20px;padding:14px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
            .hm-bill-row{display:flex;align-items:center;justify-content:space-between;gap:12px}
            .hm-bill small{display:block;color:var(--ui-muted);font-size:12px}
            .hm-bill strong{font-size:20px}
            .hm-pay{padding:9px 16px;border-radius:10px;background:#7c3aed;color:#fff;font-size:14px;font-weight:700;text-decoration:none}
            .hm-bar{height:6px;margin:10px 0 6px;overflow:hidden;border-radius:9px;background:var(--ui-line)}
            .hm-bar i{display:block;height:100%;background:linear-gradient(90deg,#7c3aed,#ec4899)}
            .hm-due{display:block;font-size:12px;color:var(--ui-muted)}
            .hm-due.late{color:#dc2626}
            .hm-sec{display:flex;justify-content:space-between;margin:0 0 8px;font-weight:700}
            .hm-sec a{font-size:13px;font-weight:400;color:#7c3aed;text-decoration:none}
            .hm-tx{display:flex;align-items:center;gap:12px;margin:0 0 8px;padding:12px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface);color:var(--ui-text);text-decoration:none}
            .hm-tx .ic{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:rgba(124,58,237,.14)}
            .hm-tx .ic svg{width:22px;height:22px;fill:none;stroke:#7c3aed;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
            .hm-tx .nm{flex:1}
            .hm-tx small{display:block;color:var(--ui-muted)}
        </style>
    @endpush

    <section class="hm-head">
        @php
            $hour = (int) now(\App\Services\InvoicePeriod::TZ)->format('G');
            $greet = match (true) {
                $hour >= 4 && $hour < 11 => 'pagi',
                $hour >= 11 && $hour < 15 => 'siang',
                $hour >= 15 && $hour < 18 => 'sore',
                default => 'malam',
            };
        @endphp
        <h2>Hey {{ $customer->name }}, Selamat {{ $greet }} 👋</h2>
        <small>ID : {{ $customer->code }}</small>
        <div class="hm-pkg">
            <span class="hm-pkg-ic"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r="1" fill="#7c3aed"/></svg></span>
            <div>
                <small>Paket internet</small>
                <strong>{{ $packageName }}</strong>
            </div>
        </div>
    </section>

    <div class="hm-stats">
        <div class="hm-stat">
            <small>Status koneksi</small>
            <b class="tone-{{ $connection['tone'] }}"><span class="hm-dot"></span>{{ $connection['label'] }}</b>
            @if ($connection['note'])
                <small>{{ $connection['note'] }}</small>
            @endif
        </div>
        <div class="hm-stat">
            <small>Status layanan</small>
            <b class="tone-{{ $service['tone'] }}"><span class="hm-dot"></span>{{ $service['label'] }}</b>
            @if ($service['label'] !== 'Aktif')
                <small>{{ $service['note'] }}</small>
            @endif
        </div>
    </div>

    <div class="hm-cards">
        <section class="hm-card wide" style="--a:#f59e0b">
            <div class="hm-bill-row">
                <div>
                    <small>{{ $openCount > 0 ? 'Sisa tagihan ('.$openCount.' invoice)' : 'Sisa tagihan' }}</small>
                    <strong>Rp{{ number_format($outstanding, 0, ',', '.') }}</strong>
                </div>
                @if ($openCount > 0)
                    <a class="hm-pay" href="{{ route('portal.pay') }}">Bayar</a>
                @endif
            </div>
            @if ($openCount > 0)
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
                <span class="hm-due">Semua tagihan sudah lunas. Terima kasih!</span>
            @endif
        </section>

        <section class="hm-card" style="--a:#7c3aed">
            <small>Tagihan per bulan</small>
            <strong>Rp{{ number_format($monthly['total'], 0, ',', '.') }}</strong>
            @if ($monthly['tax'] > 0)
                <small>termasuk pajak Rp{{ number_format($monthly['tax'], 0, ',', '.') }}</small>
            @endif
            @if ($monthly['discount'] > 0)
                <span class="hm-disc">Diskon Rp{{ number_format($monthly['discount'], 0, ',', '.') }}
                    <small>dari harga paket Rp{{ number_format($monthly['packagePrice'], 0, ',', '.') }}</small>
                </span>
            @endif
        </section>

        <section class="hm-card" style="--a:#16a34a">
            <small>Saldo pelanggan</small>
            <strong>Rp{{ number_format($balance, 0, ',', '.') }}</strong>
            <small>Titip saldo</small>
        </section>
    </div>

    @if ($usage['enabled'])
        <section class="hm-card" style="--a:#3b82f6;margin:0 0 20px">
            <small>Pemakaian data bulan ini</small>
            <strong>{{ $usage['total'] }}</strong>
        </section>
    @endif

    <div class="hm-sec">
        <span>Transaksi terakhir</span>
        <a href="{{ route('portal.history') }}">Lihat semua</a>
    </div>

    @forelse ($recent as $receipt)
        <a class="hm-tx" href="{{ route('portal.receipts.show', $receipt->id) }}">
            <span class="ic"><svg viewBox="0 0 24 24" aria-hidden="true">
                @switch($receipt->method)
                    @case('qris')
                        <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v7M14 20h3"/>
                        @break
                    @case('va')
                        <path d="M3 10l9-6 9 6zM5 10v8M9 10v8M15 10v8M19 10v8M3 20h18"/>
                        @break
                    @case('minimarket')
                        <path d="M4 9l1.5-5h13L20 9zM5 9v11h14V9M10 20v-5h4v5"/>
                        @break
                    @default
                        <rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>
                @endswitch
            </svg></span>
            <span class="nm">
                {{ match ($receipt->method) { 'cash' => 'Tunai', 'qris' => 'QRIS', 'minimarket' => 'Minimarket', 'va' => 'Virtual Account', default => 'Transfer bank' } }}
                <small>{{ $receipt->paid_on->format('d/m/Y') }}</small>
            </span>
            <b>Rp{{ number_format((int) $receipt->amount, 0, ',', '.') }}</b>
        </a>
    @empty
        <p class="pt-muted">Belum ada pembayaran.</p>
    @endforelse
@endsection
