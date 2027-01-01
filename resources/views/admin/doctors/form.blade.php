@extends('layouts.admin')
@section('title', $doctor->exists ? 'Ubah Akun Dokter' : 'Tambah Dokter')

@section('content')
<section class="panel" style="max-width:520px">
    <div class="panel-head"><h2>{{ $doctor->exists ? $doctor->name : 'Akun Dokter Baru' }}</h2></div>
    <div class="panel-body">
        <form method="POST" action="{{ $doctor->exists ? route('admin.doctors.update', $doctor) : route('admin.doctors.store') }}" novalidate>
            @csrf
            @if ($doctor->exists) @method('PUT') @endif
            <div class="field">
                <label for="name">Nama Dokter</label>
                <input id="name" name="name" type="text" value="{{ old('name', $doctor->name) }}" maxlength="100" placeholder="drg. Nama Lengkap" autocomplete="off" required>
                @error('name') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div class="field">
                <label for="username">Username</label>
                <input id="username" name="username" type="text" value="{{ old('username', $doctor->username) }}" maxlength="50" placeholder="untuk login" autocomplete="off" autocapitalize="none" required>
                @error('username') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div class="field">
                <label for="password">{{ $doctor->exists ? 'Password Baru (kosongkan bila tidak diganti)' : 'Password' }}</label>
                <input id="password" name="password" type="password" placeholder="Minimal 8 karakter" autocomplete="new-password" @required(! $doctor->exists)>
                @error('password') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Ulangi Password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" @required(! $doctor->exists)>
            </div>
            <div class="actions">
                <button type="submit" class="btn btn-primary">{{ $doctor->exists ? 'Simpan Perubahan' : 'Buat Akun' }}</button>
                <a href="{{ route('admin.doctors.index') }}" class="btn btn-outline">Batal</a>
            </div>
        </form>
    </div>
</section>
@endsection
