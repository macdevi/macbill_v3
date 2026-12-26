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

    <section class="pt-card">
        <h2>Kirim pesan ke admin</h2>
        <p class="pt-muted">Laporkan keluhan layanan atau masalah tagihan. Admin menanganinya dari aplikasi.</p>
        <form method="POST" action="{{ route('portal.requests.store') }}">
            @csrf
            <label class="pt-label" for="req-type">Jenis</label>
            <select id="req-type" name="type" class="pt-field">
                <option value="complaint" @selected(old('type') === 'complaint')>Keluhan layanan</option>
                <option value="billing" @selected(old('type') === 'billing')>Masalah tagihan</option>
            </select>
            <label class="pt-label" for="req-message">Pesan</label>
            <textarea id="req-message" name="message" class="pt-field" rows="4" maxlength="1000" required>{{ old('message') }}</textarea>
            <p><button type="submit" class="pt-btn">Kirim</button></p>
        </form>

        @if ($requests->isNotEmpty())
            <h3>Pesan terakhir</h3>
            <table class="pt-table">
                <tbody>
                    @foreach ($requests as $item)
                        <tr>
                            <td>
                                <strong>{{ $item->typeLabel() }}</strong>
                                <div class="pt-muted">{{ \Illuminate\Support\Str::limit((string) $item->message, 60) }}</div>
                                <div class="pt-muted">{{ $item->created_at?->locale('id')->translatedFormat('j M Y') }}</div>
                                @if ($item->admin_note && in_array($item->status, ['done', 'rejected'], true))
                                    <div class="pt-muted">Balasan admin: {{ $item->admin_note }}</div>
                                @endif
                            </td>
                            <td style="text-align:right">{{ $item->statusLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
