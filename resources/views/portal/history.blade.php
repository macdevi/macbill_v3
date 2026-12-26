@extends('portal.layout')

@section('title', 'Riwayat')

@section('content')
    @include('portal.partials.billing-tabs', ['active' => 'history'])

    <h2 class="bl-sr">Riwayat pembayaran</h2>

    @php
        $rows = $receipts
            ->map(fn ($r) => ['at' => $r->created_at, 'receipt' => $r, 'use' => null])
            ->concat($balanceUses->map(fn ($u) => ['at' => $u->created_at, 'receipt' => null, 'use' => $u]))
            ->sortByDesc(fn ($row) => $row['at']?->getTimestamp() ?? 0)
            ->values();
    @endphp

    @forelse ($rows as $row)
        @if ($row['receipt'])
            @php
                $receipt = $row['receipt'];
                $void = $receipt->status === 'void';
                $snap = (array) $receipt->receipt_snapshot;
                $credit = (int) ($snap['credit_added'] ?? 0);
            @endphp
            <a class="bl-item" style="--a:{{ $void ? '#dc2626' : '#16a34a' }}" href="{{ route('portal.receipts.show', $receipt->id) }}">
                <div class="bl-row">
                    <span class="bl-ic"><svg viewBox="0 0 24 24" aria-hidden="true">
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
                    <div class="bl-grow">
                        <span class="bl-no">{{ match ($receipt->method) { 'cash' => 'Tunai', 'qris' => 'QRIS', 'minimarket' => 'Minimarket', 'va' => 'Virtual Account', default => 'Transfer bank' } }}</span>
                        <small class="bl-sub">NOTA-{{ str_pad((string) $receipt->id, 8, '0', STR_PAD_LEFT) }} &middot; {{ $receipt->paid_on->format('d/m/Y') }}</small>
                    </div>
                    <div style="text-align:right">
                        <span @class(['bl-amt', 'void' => $void])>Rp{{ number_format((int) $receipt->amount, 0, ',', '.') }}</span>
                        <span class="bl-badge {{ $void ? 'bad' : 'ok' }}" style="display:block;margin-top:3px">{{ $void ? 'Dibatalkan' : 'Diterima' }}</span>
                    </div>
                </div>
                @unless ($void)
                    @foreach ((array) ($snap['allocations'] ?? []) as $al)
                        <small class="bl-sub" style="margin-top:4px">Bayar {{ $al['number'] ?? '-' }} &minus; Rp{{ number_format((int) ($al['allocated'] ?? 0), 0, ',', '.') }}</small>
                    @endforeach
                    @if ($credit > 0)
                        <small class="bl-sub">Titip saldo + Rp{{ number_format($credit, 0, ',', '.') }}</small>
                    @endif
                @endunless
            </a>
        @else
            @php $use = $row['use']; @endphp
            <section class="bl-item" style="--a:#3b82f6">
                <div class="bl-row">
                    <span class="bl-ic"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM3 7l13-3v3M16 14h2"/></svg></span>
                    <div class="bl-grow">
                        <span class="bl-no">Saldo dipakai</span>
                        <small class="bl-sub">{{ $use->invoice?->number ?? 'Invoice' }} &middot; {{ $use->created_at?->timezone(\App\Services\InvoicePeriod::TZ)->format('d/m/Y') }}</small>
                    </div>
                    <div style="text-align:right">
                        <span class="bl-amt">&minus;Rp{{ number_format(abs((int) $use->amount), 0, ',', '.') }}</span>
                        <span class="bl-badge info" style="display:block;margin-top:3px">Dari titip saldo</span>
                    </div>
                </div>
            </section>
        @endif
    @empty
        <p class="pt-muted">Belum ada pembayaran.</p>
    @endforelse
@endsection
