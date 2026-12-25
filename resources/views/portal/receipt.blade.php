@extends('portal.layout')

@section('title', 'Nota')

@section('content')
    <section class="pt-card">
        <pre class="pt-pre">{{ $text }}</pre>
    </section>

    @if ($proofUrl)
        <p><a class="pt-btn" href="{{ $proofUrl }}" target="_blank" rel="noopener">Kirim bukti ke admin wilayah</a></p>
    @endif
    <p><a href="{{ route('portal.history') }}">Kembali ke riwayat</a></p>
@endsection
