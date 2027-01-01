@extends('layouts.admin')
@section('title', 'Pindahkan Jadwal')

@section('content')
<section class="panel" style="max-width:560px">
    <div class="panel-head"><h2>{{ $reg->patient->name }}</h2><span>{{ $reg->booking_code }}</span></div>
    <div class="panel-body">
        <p class="text-block" style="margin-bottom:16px">Jadwal sekarang: <b>{{ $reg->visit_date->translatedFormat('l, d F Y') }} · {{ $reg->time_label }}</b>@if ($reg->queue_number) · nomor {{ $reg->queue_number }}@endif</p>
        <form method="POST" action="{{ route('admin.registrations.reschedule.update', $reg) }}" novalidate>
            @csrf @method('PUT')
            @include('admin.partials.slot-picker')
            <button type="submit" class="btn btn-primary btn-block">Simpan Jadwal Baru</button>
        </form>
        @if ($reg->isVerified())<p class="hint">Nomor antrean ikut berubah sesuai jam baru.</p>@endif
    </div>
</section>
@endsection
