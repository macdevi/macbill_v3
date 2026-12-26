@extends('portal.layout')

@section('title', 'Paket')

@push('head')
<style>
    .pk-hero{margin:0 0 16px;padding:22px 20px;border-radius:20px;color:#fff;background:linear-gradient(135deg,#7c3aed,#4f46e5);box-shadow:0 10px 24px rgba(79,70,229,.28)}
    .pk-eyebrow{display:block;font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;opacity:.85}
    .pk-hero h1{margin:6px 0 2px;font-size:26px}
    .pk-price{font-size:22px;font-weight:700}
    .pk-price small{font-size:13px;font-weight:500;opacity:.8}
    .pk-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
    .pk-chips span{padding:6px 12px;border-radius:999px;background:rgba(255,255,255,.18);font-size:13px;font-weight:600}
    .pk-status{margin:0 0 16px;padding:16px;border-radius:16px;border:1px solid var(--ui-line);border-left-width:5px;background:var(--ui-surface)}
    .pk-status.wait{border-left-color:#f59e0b;background:#fffbeb}
    .pk-status.ok{border-left-color:#16a34a;background:#f0fdf4}
    .pk-status p{margin:6px 0 0}
    .pk-steps{display:flex;gap:8px;margin:0 0 16px;padding:0;list-style:none;counter-reset:s}
    .pk-steps li{flex:1;padding:10px 8px;border:1px solid var(--ui-line);border-radius:12px;background:var(--ui-surface);font-size:12px;font-weight:600;text-align:center;counter-increment:s}
    .pk-steps li::before{content:counter(s);display:block;margin:0 auto 4px;width:22px;height:22px;border-radius:999px;background:#7c3aed;color:#fff;line-height:22px}
    .pk-title{margin:20px 0 4px;font-size:18px}
    .pk-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:12px 0 16px}
    .pk-card{position:relative;padding:16px;border:1px solid var(--ui-line);border-radius:16px;background:var(--ui-surface)}
    .pk-card h3{margin:8px 0 2px;font-size:18px}
    .pk-tag{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.04em;text-transform:uppercase;background:#e5e7eb;color:#374151}
    .pk-card.up .pk-tag{background:#dcfce7;color:#166534}
    .pk-card.down .pk-tag{background:#fef3c7;color:#92400e}
    .pk-card .pk-price{font-size:20px}
    .pk-card .pk-price small{color:var(--ui-muted)}
    .pk-facts{margin:12px 0;padding:0;list-style:none;font-size:14px}
    .pk-facts li{display:flex;justify-content:space-between;gap:8px;padding:6px 0;border-bottom:1px dashed var(--ui-line)}
    .pk-facts li span{color:var(--ui-muted)}
    .pk-facts em{font-style:normal;font-size:12px;font-weight:700}
    .pk-pos{color:#16a34a}.pk-neg{color:#d97706}
    .pk-ask summary{list-style:none;cursor:pointer;display:block;padding:11px 14px;border-radius:10px;background:#7c3aed;color:#fff;font-weight:700;text-align:center}
    .pk-ask summary::-webkit-details-marker{display:none}
    .pk-ask form{margin-top:10px;padding:12px;border-radius:12px;background:rgba(124,58,237,.07)}
    .pk-ask p{margin:0 0 10px;font-size:13px}
    .pk-send{width:100%}
    .pk-hist{display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid var(--ui-line);font-size:14px}
    .pk-hist:last-child{border-bottom:0}
    .pk-badge{align-self:flex-start;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#e5e7eb;color:#374151;white-space:nowrap}
    .pk-badge.pending{background:#fef3c7;color:#92400e}
    .pk-badge.approved,.pk-badge.done{background:#dcfce7;color:#166534}
    .pk-badge.rejected{background:#fee2e2;color:#991b1b}
</style>
@endpush

@section('content')
    @php
        $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
        $rp = fn ($value) => 'Rp '.number_format((int) $value, 0, ',', '.');
        $nextLabel = $nextDate?->locale('id')->translatedFormat('j F Y');
    @endphp

    <section class="pk-hero">
        <span class="pk-eyebrow">Paket aktif</span>
        @if ($current)
            <h1>{{ $current->name }}</h1>
            <div class="pk-price">{{ $rp($current->monthly_price) }}<small> / bulan</small></div>
            <div class="pk-chips">
                <span>&darr; {{ $current->download_mbps !== null ? $fmt($current->download_mbps).' Mbps' : '-' }}</span>
                <span>&uarr; {{ $current->upload_mbps !== null ? $fmt($current->upload_mbps).' Mbps' : '-' }}</span>
                <span>{{ $current->service_type === 'pppoe' ? 'PPPoE' : 'IP statis' }}</span>
            </div>
            @if ($customer->price_mode === 'custom')
                <p style="margin:12px 0 0;font-size:13px;opacity:.9">Anda memakai harga khusus. Admin menyesuaikannya bila paket berubah.</p>
            @endif
        @else
            <h1>Belum diatur</h1>
            <p style="margin:6px 0 0">Hubungi admin untuk mengatur paket Anda.</p>
        @endif
    </section>

    @if ($active)
        @php $isApproved = $active->status === 'approved'; @endphp
        <section class="pk-status {{ $isApproved ? 'ok' : 'wait' }}">
            <strong>{{ $isApproved ? 'Disetujui admin' : 'Menunggu persetujuan admin' }}</strong>
            <p>{{ $active->currentPackage?->name ?? '-' }} &rarr; <b>{{ $active->requestedPackage?->name ?? '-' }}</b></p>
            <p class="pt-muted">
                @if ($isApproved)
                    Paket baru berlaku mulai {{ $active->effective_from?->locale('id')->translatedFormat('j F Y') }}.
                    Tagihan yang sudah terbit tidak berubah.
                @else
                    Diajukan {{ $active->created_at?->locale('id')->diffForHumans() }}.
                    Setelah disetujui, paket baru berlaku mulai periode tagihan berikutnya.
                @endif
            </p>
            @if (! $isApproved)
                <form method="POST" action="{{ route('portal.packages.cancel', $active->id) }}" style="margin-top:10px">
                    @csrf
                    <button type="submit" class="pt-link">Batalkan permintaan</button>
                </form>
            @endif
        </section>
    @else
        <ol class="pk-steps" aria-label="Alur perubahan paket">
            <li>Ajukan paket</li>
            <li>Admin menyetujui</li>
            <li>Berlaku periode berikutnya</li>
        </ol>
    @endif

    <h2 class="pk-title">Pilih paket lain</h2>
    <p class="pt-muted" style="margin:0">
        Perubahan menunggu persetujuan admin dan berlaku
        {{ $nextLabel ? 'mulai sekitar '.$nextLabel : 'mulai periode tagihan berikutnya' }}.
        Tagihan yang sudah terbit tidak berubah.
    </p>

    @if ($locked)
        <div class="pt-alert err" style="margin-top:12px">Layanan sedang diisolir. Pengajuan paket tersedia setelah layanan aktif kembali.</div>
    @endif

    <div class="pk-grid">
        @forelse ($offers as $offer)
            @php
                $diff = (int) $offer->monthly_price - (int) ($current?->monthly_price ?? 0);
                $kind = $diff > 0 ? 'up' : ($diff < 0 ? 'down' : 'same');
                $tag = ['up' => 'Upgrade', 'down' => 'Downgrade', 'same' => 'Setara'][$kind];
                $dl = ($current && $current->download_mbps !== null && $offer->download_mbps !== null)
                    ? (float) $offer->download_mbps - (float) $current->download_mbps : null;
                $ul = ($current && $current->upload_mbps !== null && $offer->upload_mbps !== null)
                    ? (float) $offer->upload_mbps - (float) $current->upload_mbps : null;
            @endphp
            <article class="pk-card {{ $kind }}">
                <span class="pk-tag">{{ $tag }}</span>
                <h3>{{ $offer->name }}</h3>
                <div class="pk-price">{{ $rp($offer->monthly_price) }}<small> / bulan</small></div>
                <ul class="pk-facts">
                    <li>
                        <span>Download</span>
                        <b>{{ $offer->download_mbps !== null ? $fmt($offer->download_mbps).' Mbps' : '-' }}
                            @if ($dl !== null && $dl != 0)
                                <em class="{{ $dl > 0 ? 'pk-pos' : 'pk-neg' }}">{{ $dl > 0 ? '+' : '-' }}{{ $fmt(abs($dl)) }}</em>
                            @endif
                        </b>
                    </li>
                    <li>
                        <span>Upload</span>
                        <b>{{ $offer->upload_mbps !== null ? $fmt($offer->upload_mbps).' Mbps' : '-' }}
                            @if ($ul !== null && $ul != 0)
                                <em class="{{ $ul > 0 ? 'pk-pos' : 'pk-neg' }}">{{ $ul > 0 ? '+' : '-' }}{{ $fmt(abs($ul)) }}</em>
                            @endif
                        </b>
                    </li>
                    <li>
                        <span>Selisih harga</span>
                        <b class="{{ $diff > 0 ? 'pk-neg' : ($diff < 0 ? 'pk-pos' : '') }}">
                            {{ $diff > 0 ? '+' : ($diff < 0 ? '-' : '') }}{{ $rp(abs($diff)) }}
                        </b>
                    </li>
                </ul>

                @if (! $active && ! $locked)
                    <details class="pk-ask">
                        <summary>Ajukan paket ini</summary>
                        <form method="POST" action="{{ route('portal.packages.store') }}">
                            @csrf
                            <input type="hidden" name="package_id" value="{{ $offer->id }}">
                            <p>
                                Pindah ke <b>{{ $offer->name }}</b>? Berlaku {{ $nextLabel ? 'mulai sekitar '.$nextLabel : 'mulai periode tagihan berikutnya' }}
                                setelah disetujui admin.
                            </p>
                            <button type="submit" class="pt-btn pk-send">Kirim permintaan</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <div class="pt-card" style="grid-column:1/-1;margin:0">
                <p class="pt-muted" style="margin:0">Belum ada paket lain yang ditawarkan untuk layanan Anda.</p>
            </div>
        @endforelse
    </div>

    @if ($history->isNotEmpty())
        <section class="pt-card">
            <h2>Riwayat permintaan</h2>
            @foreach ($history as $item)
                <div class="pk-hist">
                    <div>
                        {{ $item->currentPackage?->name ?? '-' }} &rarr; <b>{{ $item->requestedPackage?->name ?? '-' }}</b>
                        <div class="pt-muted">{{ $item->created_at?->locale('id')->translatedFormat('j M Y') }}</div>
                        @if ($item->admin_note && in_array($item->status, ['done', 'rejected'], true))
                            <div class="pt-muted">Catatan admin: {{ $item->admin_note }}</div>
                        @endif
                    </div>
                    <span class="pk-badge {{ $item->status }}">{{ $item->statusLabel() }}</span>
                </div>
            @endforeach
        </section>
    @endif
@endsection
