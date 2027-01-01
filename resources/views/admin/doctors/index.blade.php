@extends('layouts.admin')
@section('title', 'Akun Dokter')

@section('content')
<div class="toolbar">
    <span class="hint" style="margin:0">Dokter aktif bisa login dan dipilih pasien saat mendaftar.</span>
    <a href="{{ route('admin.doctors.create') }}" class="btn btn-primary btn-sm">+ Tambah Dokter</a>
</div>
<section class="panel" style="overflow-x:auto">
    <div class="panel-head"><h2>Daftar Dokter</h2><span>{{ $doctors->where('is_active', true)->count() }} aktif</span></div>
    @if ($doctors->isEmpty())
        <div class="empty">Belum ada akun dokter.</div>
    @else
        <table class="tbl">
            <thead><tr><th>Nama Dokter</th><th>Username</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @foreach ($doctors as $d)
                    <tr>
                        <td><b>{{ $d->name }}</b></td>
                        <td>{{ $d->username }}</td>
                        <td><span class="badge {{ $d->is_active ? '' : 'badge-off' }}">{{ $d->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td>
                            <div class="actions">
                                @if ($d->is_active)<a href="{{ route('admin.schedule.index', ['doctor_id' => $d->id]) }}" class="btn btn-soft btn-sm">Jadwal</a>@endif
                                <a href="{{ route('admin.doctors.edit', $d) }}" class="btn btn-outline btn-sm">Ubah</a>
                                <form method="POST" action="{{ route('admin.doctors.toggle', $d) }}" @if ($d->is_active) onsubmit="return confirm('Nonaktifkan akun dokter ini?')" @endif>
                                    @csrf
                                    <button class="btn btn-sm {{ $d->is_active ? 'btn-danger' : 'btn-outline' }}" type="submit">{{ $d->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
