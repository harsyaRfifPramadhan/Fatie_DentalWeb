@extends('register.layout')
@section('title', 'Cek Antrean')

@section('content')
@php
    // Nama disamarkan karena halaman ini terbuka untuk siapa pun yang memegang kode
    $masked = $reg ? collect(explode(' ', $reg->patient->name))->map(fn ($w) => mb_substr($w, 0, 2) . str_repeat('*', max(0, mb_strlen($w) - 2)))->implode(' ') : '';
    $info = $reg ? match ($reg->status_label) {
        'Menunggu ACC' => 'Pendaftaran Anda sedang diperiksa admin. Nomor antrean terbit setelah dikonfirmasi.',
        'Terjadwal' => 'Jadwal sudah dikonfirmasi. Datang 10 menit lebih awal dan lapor ke admin agar masuk antrean.',
        'Hadir' => $ahead ? "Ada $ahead pasien sebelum Anda." : 'Anda berikutnya, mohon bersiap.',
        'Diperiksa' => 'Giliran Anda, silakan masuk ke ruang periksa.',
        'Selesai' => 'Kunjungan selesai. Terima kasih.',
        'Tidak Hadir' => 'Anda tercatat tidak hadir. Hubungi klinik untuk menjadwalkan ulang.',
    } : '';
@endphp
<div class="rg-success rg-card">
    <h1>Cek Antrean</h1>
    <p>Masukkan kode booking yang Anda terima saat mendaftar.</p>
    <form method="GET" action="{{ route('queue.check') }}" class="rg-check">
        <input name="kode" type="text" value="{{ $code }}" maxlength="20" placeholder="FDC-270102-AB12" aria-label="Kode booking" autocomplete="off" required>
        <button class="btn btn-primary" type="submit">{{ $reg ? 'Perbarui' : 'Cek' }}</button>
    </form>

    @if ($reg)
        @if ($reg->queue_number)
            <p>Nomor antrean Anda</p>
            <div class="code">{{ $reg->queue_number }}</div>
        @endif
        <table class="rg-summary">
            <tr><td>Status</td><td>@include('partials.status')</td></tr>
            <tr><td>Nama</td><td>{{ $masked }}</td></tr>
            <tr><td>Jadwal</td><td>{{ $reg->visit_date->translatedFormat('l, d F Y') }} · {{ $reg->time_label }} WIB</td></tr>
            @if ($reg->doctor)<tr><td>Dokter</td><td>{{ $reg->doctor->name }}</td></tr>@endif
        </table>
        <div class="alert alert-success" style="text-align:left">{{ $info }}</div>
    @elseif ($code !== '')
        <div class="alert alert-error">Kode tidak ditemukan atau pendaftaran sudah dibatalkan. Periksa kembali kode Anda atau hubungi klinik.</div>
    @endif
</div>
@endsection
