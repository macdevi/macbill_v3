@extends('portal.layout')

@section('title', 'Bantuan')

@push('head')
<style>
    .hp-head{display:flex;align-items:center;gap:12px;margin:0 0 6px}
    .hp-ico{flex:none;width:42px;height:42px;display:flex;align-items:center;justify-content:center;border-radius:12px;background:rgba(124,58,237,.12)}
    .hp-ico svg{width:22px;height:22px;stroke:#7c3aed;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round;fill:rgba(124,58,237,.15)}
    .hp-head h2{margin:0}
    .hp-lead{margin:0 0 16px;line-height:1.55}
    .hp-wa{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;padding:14px 18px;border:1px solid #15803d;border-radius:12px;background:#16a34a;color:#fff;font:700 16px inherit;text-decoration:none;box-shadow:0 2px 8px rgba(22,163,74,.25)}
    .hp-wa svg{width:22px;height:22px;fill:#fff}
    .hp-note{margin:10px 0 0;font-size:13px;line-height:1.5}
    .hp-empty{padding:12px 14px;border:1px dashed var(--ui-line-strong);border-radius:12px;font-size:14px}
    .hp-form select.pt-field,.hp-form textarea.pt-field{font-family:inherit}
    .hp-form textarea.pt-field{min-height:120px;resize:vertical;line-height:1.5}
    .hp-count{display:block;margin-top:6px;text-align:right;font-size:12px;color:var(--ui-muted)}
    .hp-send{width:100%;margin-top:14px;text-align:center}
    .hp-sub{margin:24px 0 10px;font-size:16px}
    .hp-item{margin:0 0 10px;padding:14px;border:1px solid var(--ui-line);border-radius:12px;background:var(--ui-surface)}
    .hp-row{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .hp-msg{margin:8px 0 6px;font-size:14px;line-height:1.5;word-break:break-word}
    .hp-date{font-size:12px;color:var(--ui-muted)}
    .hp-badge{flex:none;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;background:rgba(245,158,11,.15);color:#b45309}
    .hp-badge.ok{background:rgba(22,163,74,.14);color:#15803d}
    .hp-badge.no{background:rgba(220,38,38,.12);color:#b91c1c}
    .hp-reply{margin-top:10px;padding:10px 12px;border-left:3px solid #7c3aed;border-radius:8px;background:rgba(124,58,237,.07);font-size:13px;line-height:1.5}
    .hp-reply b{display:block;margin-bottom:2px;font-size:12px;color:#7c3aed}
</style>
@endpush

@section('content')
    <section class="pt-card">
        <div class="hp-head">
            <span class="hp-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg></span>
            <h2>Bantuan</h2>
        </div>
        <p class="pt-muted hp-lead">
            Ada gangguan atau pertanyaan tentang tagihan? Hubungi admin
            @if ($areaName !== '') wilayah {{ $areaName }} @else wilayah Anda @endif
            lewat WhatsApp.
        </p>

        @if ($helpUrl)
            <a class="hp-wa" href="{{ $helpUrl }}" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.2-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.8s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.1.1.3 0 .5l-.4.6c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.1 1 2 1.3 2.300 1.4.3.1.5.1.6-.1l.9-1.1c.2-.3.4-.2.6-.1l1.900.9c.3.1.5.2.5.3.100.2.100.7-.100 1.300z"/></svg>
                Chat admin via WhatsApp
            </a>
            <p class="pt-muted hp-note">Pesan otomatis memuat nama dan kode pelanggan Anda ({{ $customer->code }}).</p>
        @else
            <div class="hp-empty pt-muted">Nomor WhatsApp admin wilayah Anda belum diatur. Silakan hubungi admin lewat jalur lain.</div>
        @endif
    </section>

    <section class="pt-card">
        <h2>Kirim pesan ke admin</h2>
        <p class="pt-muted hp-lead">Laporkan keluhan layanan atau masalah tagihan. Admin menanganinya dari aplikasi.</p>
        <form method="POST" action="{{ route('portal.requests.store') }}" class="hp-form">
            @csrf
            <label class="pt-label" for="req-type" style="margin-top:0">Jenis</label>
            <select id="req-type" name="type" class="pt-field">
                <option value="complaint" @selected(old('type') === 'complaint')>Keluhan layanan</option>
                <option value="billing" @selected(old('type') === 'billing')>Masalah tagihan</option>
            </select>
            <label class="pt-label" for="req-message">Pesan</label>
            <textarea id="req-message" name="message" class="pt-field" rows="5" maxlength="1000" placeholder="Tulis keluhan atau pertanyaan Anda" required>{{ old('message') }}</textarea>
            <span class="hp-count"><span id="req-count">0</span>/1000</span>
            <button type="submit" class="pt-btn hp-send">Kirim</button>
        </form>

        <h3 class="hp-sub">Pesan terakhir</h3>
        @forelse ($requests as $item)
            @php
                $badge = $item->status === 'done' ? 'ok' : ($item->status === 'rejected' ? 'no' : '');
            @endphp
            <div class="hp-item">
                <div class="hp-row">
                    <strong>{{ $item->typeLabel() }}</strong>
                    <span class="hp-badge {{ $badge }}">{{ $item->statusLabel() }}</span>
                </div>
                <div class="hp-msg">{{ \Illuminate\Support\Str::limit((string) $item->message, 100) }}</div>
                <div class="hp-date">{{ $item->created_at?->locale('id')->translatedFormat('j M Y') }}</div>
                @if ($item->admin_note && in_array($item->status, ['done', 'rejected'], true))
                    <div class="hp-reply"><b>Balasan admin</b>{{ $item->admin_note }}</div>
                @endif
            </div>
        @empty
            <div class="hp-empty pt-muted">Belum ada pesan yang Anda kirim.</div>
        @endforelse
    </section>

    <script>
        (function () {
            var t = document.getElementById('req-message');
            var c = document.getElementById('req-count');
            if (!t || !c) return;
            function u() { c.textContent = t.value.length; }
            t.addEventListener('input', u);
            u();
        })();
    </script>
@endsection
