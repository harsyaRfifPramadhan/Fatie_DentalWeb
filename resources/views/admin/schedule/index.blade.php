@extends('layouts.admin')
@section('title', 'Jadwal Dokter')

@section('content')
@if ($errors->any())
    <div class="alert alert-error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

@if ($doctors->count() > 1)
    <div class="class-chips">
        @foreach ($doctors as $d)
            <a href="{{ route('admin.schedule.index', ['doctor_id' => $d->id]) }}" class="{{ $d->id === $doctor->id ? 'on' : '' }}">{{ $d->name }}</a>
        @endforeach
    </div>
@endif

@if ($affected->isNotEmpty())
    <section class="panel panel-gap">
        <div class="panel-head"><h2>Perlu Dipindahkan</h2><span>{{ $affected->count() }} pasien tidak cocok dengan jadwal</span></div>
        <table class="tbl">
            <thead><tr><th>Jadwal</th><th>Nama Pasien</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach ($affected as $r)
                    <tr>
                        <td><b>{{ $r->visit_date->translatedFormat('D, d M Y') }}</b> · {{ $r->time_label }}</td>
                        <td><b>{{ $r->patient->name }}</b><div class="muted">{{ $r->patient->phone }}</div></td>
                        <td>@include('partials.status', ['reg' => $r])</td>
                        <td><a href="{{ route('admin.registrations.reschedule', $r) }}" class="btn btn-primary btn-sm">Pindahkan</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endif

<section class="panel panel-gap">
    <div class="panel-head"><h2>Jadwal Mingguan</h2><span>{{ $doctor->name }}</span></div>
    <form method="POST" action="{{ route('admin.schedule.weekly') }}" novalidate>
        @csrf @method('PUT')
        <input type="hidden" name="doctor_id" value="{{ $doctor->id }}">
        <table class="tbl sched">
            <thead><tr><th>Hari</th><th>Praktik</th><th>Jam Buka</th><th>Jam Tutup</th><th>Istirahat (opsional)</th><th>Kuota / Slot</th></tr></thead>
            <tbody>
                @foreach (\App\Services\ClinicSchedule::DAYS as $day => $name)
                    @php
                        $w = $weekly[$day];
                        $val = fn ($f) => old("days.$day.$f", old('days') ? null : $w->$f);
                    @endphp
                    <tr>
                        <td><b>{{ $name }}</b></td>
                        <td><label class="switch"><input type="checkbox" name="days[{{ $day }}][is_open]" value="1" @checked($val('is_open'))> Buka</label></td>
                        <td><input type="time" name="days[{{ $day }}][open]" value="{{ $val('open') }}" aria-label="Jam buka {{ $name }}"></td>
                        <td><input type="time" name="days[{{ $day }}][close]" value="{{ $val('close') }}" aria-label="Jam tutup {{ $name }}"></td>
                        <td class="pair"><input type="time" name="days[{{ $day }}][break_start]" value="{{ $val('break_start') }}" aria-label="Mulai istirahat {{ $name }}"> – <input type="time" name="days[{{ $day }}][break_end]" value="{{ $val('break_end') }}" aria-label="Selesai istirahat {{ $name }}"></td>
                        <td><input type="number" min="1" max="9" name="days[{{ $day }}][capacity]" value="{{ $val('capacity') }}" aria-label="Kuota {{ $name }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="panel-body"><button class="btn btn-primary" type="submit">Simpan Jadwal Mingguan</button></div>
    </form>
</section>

<div class="cols">
    <section class="panel">
        <div class="panel-head"><h2>Perubahan Tanggal Tertentu</h2><span>mengalahkan jadwal mingguan</span></div>
        @if ($overrides->isEmpty())
            <div class="empty">Belum ada cuti atau jam khusus.</div>
        @else
            <table class="tbl">
                <thead><tr><th>Tanggal</th><th>Jadwal</th><th>Keterangan</th><th>Aksi</th></tr></thead>
                <tbody>
                    @foreach ($overrides as $o)
                        <tr>
                            <td><b>{{ \Illuminate\Support\Carbon::parse($o->date)->translatedFormat('D, d M Y') }}</b></td>
                            <td>
                                @if ($o->is_open)
                                    {{ $o->open }} – {{ $o->close }} · kuota {{ $o->capacity }}
                                    @if ($o->break_start)<div class="muted">istirahat {{ $o->break_start }} – {{ $o->break_end }}</div>@endif
                                @else
                                    <span class="badge badge-off">Libur</span>
                                @endif
                            </td>
                            <td>{{ $o->note ?: '—' }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.schedule.overrides.destroy', $o) }}" onsubmit="return confirm('Hapus perubahan jadwal ini?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="panel">
        <div class="panel-head"><h2>Tambah Libur / Jam Khusus</h2></div>
        <div class="panel-body">
            <form method="POST" action="{{ route('admin.schedule.overrides.store') }}" novalidate id="overrideForm">
                @csrf
                <input type="hidden" name="doctor_id" value="{{ $doctor->id }}">
                <div class="field">
                    <label for="date">Tanggal</label>
                    <input id="date" name="date" type="date" min="{{ now()->toDateString() }}" value="{{ old('date') }}" required>
                </div>
                <div class="field">
                    <label for="is_open">Jenis Perubahan</label>
                    <select id="is_open" name="is_open">
                        <option value="0" @selected(! old('is_open'))>Libur / cuti</option>
                        <option value="1" @selected(old('is_open'))>Praktik dengan jam khusus</option>
                    </select>
                </div>
                <div id="overrideHours">
                    <div class="field-row">
                        <div class="field"><label for="open">Jam Buka</label><input id="open" name="open" type="time" value="{{ old('open') }}"></div>
                        <div class="field"><label for="close">Jam Tutup</label><input id="close" name="close" type="time" value="{{ old('close') }}"></div>
                    </div>
                    <div class="field-row">
                        <div class="field"><label for="break_start">Istirahat Mulai</label><input id="break_start" name="break_start" type="time" value="{{ old('break_start') }}"></div>
                        <div class="field"><label for="break_end">Istirahat Selesai</label><input id="break_end" name="break_end" type="time" value="{{ old('break_end') }}"></div>
                    </div>
                    <div class="field"><label for="capacity">Kuota per Slot</label><input id="capacity" name="capacity" type="number" min="1" max="9" value="{{ old('capacity', config('clinic.online.slot_capacity')) }}"></div>
                </div>
                <div class="field"><label for="note">Keterangan (opsional)</label><input id="note" name="note" type="text" maxlength="150" value="{{ old('note') }}" placeholder="Contoh: dokter seminar"></div>
                <button type="submit" class="btn btn-primary btn-block">Simpan Perubahan</button>
            </form>
        </div>
    </section>
</div>
<script>
(() => {
    const type = document.getElementById('is_open'), hours = document.getElementById('overrideHours');
    const sync = () => hours.hidden = type.value !== '1';
    type.addEventListener('change', sync); sync();
})();
</script>
@endsection
