@extends('layouts.admin')
@section('title', 'Ganti Password')

@section('content')
<section class="panel" style="max-width:520px">
    <div class="panel-head"><h2>Ganti Password</h2><span>{{ auth()->user()->username }}</span></div>
    <div class="panel-body">
        <form method="POST" action="{{ route('admin.password.update') }}" novalidate>
            @csrf @method('PUT')
            <input type="text" name="username" value="{{ auth()->user()->username }}" autocomplete="username" hidden>
            <div class="field">
                <label for="current_password">Password Saat Ini</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                @error('current_password') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div class="field">
                <label for="password">Password Baru</label>
                <input id="password" name="password" type="password" placeholder="Minimal 8 karakter" autocomplete="new-password" required>
                @error('password') <div class="error">{{ $message }}</div> @enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Ulangi Password Baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn btn-primary">Simpan Password</button>
        </form>
    </div>
</section>
@endsection
