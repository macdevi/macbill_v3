@extends('portal.layout')

@section('title', 'Bantuan')

@section('content')
    <section class="pt-card">
        <h2>Bantuan</h2>
        <p class="pt-muted">
            Ada gangguan atau pertanyaan tentang tagihan? Hubungi admin
            @if ($areaName !== '') wilayah {{ $areaName }} @else wilayah Anda @endif
            lewat WhatsApp.
        </p>

        @if ($helpUrl)
            <p>
                <a class="pt-btn" style="background:#16a34a;border-color:#15803d;color:#fff" href="{{ $helpUrl }}" target="_blank" rel="noopener">Chat admin via WhatsApp</a>
            </p>
            <p class="pt-muted">Pesan otomatis memuat nama dan kode pelanggan Anda ({{ $customer->code }}).</p>
        @else
            <p class="pt-muted">Nomor WhatsApp admin wilayah Anda belum diatur. Silakan hubungi admin lewat jalur lain.</p>
        @endif
    </section>
@endsection
