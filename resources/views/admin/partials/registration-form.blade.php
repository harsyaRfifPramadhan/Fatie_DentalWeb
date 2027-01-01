{{-- Form pendaftaran: dipakai di dashboard (Pendaftaran Cepat) dan halaman pendaftaran baru --}}
<form method="POST" action="{{ route('admin.registrations.store') }}" novalidate>
    @csrf

    <div class="field">
        <label for="name">Nama Pasien</label>
        <input id="name" name="name" type="text" value="{{ old('name') }}" required>
        @error('name') <div class="error">{{ $message }}</div> @enderror
    </div>

    @include('admin.partials.slot-picker', ['reg' => null])

    <div class="field">
        <label for="phone">Nomor Telepon</label>
        <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="08xx-xxxx-xxxx" required>
        @error('phone') <div class="error">{{ $message }}</div> @enderror
    </div>

    <div class="field">
        <label for="complaint">Keluhan Pasien</label>
        <textarea id="complaint" name="complaint" placeholder="Contoh: gigi berlubang ngilu saat minum dingin" required>{{ old('complaint') }}</textarea>
        @error('complaint') <div class="error">{{ $message }}</div> @enderror
    </div>

    <button type="submit" class="btn btn-primary btn-block">Simpan & Proses</button>
</form>
