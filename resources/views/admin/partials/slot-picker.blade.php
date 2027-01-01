{{-- Pilih dokter, tanggal, dan slot jam sesuai Jadwal Dokter. Opsional: $reg = pendaftaran yang dipindahkan --}}
@php
    $doctors = app(\App\Services\ClinicSchedule::class)->doctors();
    $reg ??= null;
    $doctorId = old('doctor_id', $reg?->doctor_id ?? $doctors->first()?->id);
    $doctorId = ($doctors->firstWhere('id', (int) $doctorId) ?? $doctors->first())?->id; // dokter nonaktif diganti
    $pickDate = old('visit_date', $reg && ! $reg->visit_date->isPast() ? $reg->visit_date->toDateString() : now()->toDateString());
@endphp
<div class="slot-picker" data-url="{{ route('admin.schedule.slots') }}" data-ignore="{{ $reg?->id }}" data-time="{{ old('visit_time', $reg?->time_label) }}">
    @if ($doctors->count() > 1)
        <div class="field">
            <label for="doctor_id">Dokter</label>
            <select id="doctor_id" name="doctor_id">
                @foreach ($doctors as $d)<option value="{{ $d->id }}" @selected((int) $doctorId === $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        </div>
    @else
        <input type="hidden" name="doctor_id" value="{{ $doctorId }}">
    @endif
    @error('doctor_id') <div class="field"><div class="error">{{ $message }}</div></div> @enderror
    <div class="field-row">
        <div class="field">
            <label for="visit_date">Tanggal Kedatangan</label>
            <input id="visit_date" name="visit_date" type="date" value="{{ $pickDate }}" min="{{ now()->toDateString() }}" required>
            @error('visit_date') <div class="error">{{ $message }}</div> @enderror
        </div>
        <div class="field">
            <label for="visit_time">Jam Perawatan</label>
            <select id="visit_time" name="visit_time" required><option value="">Memuat…</option></select>
            @error('visit_time') <div class="error">{{ $message }}</div> @enderror
        </div>
    </div>
</div>
<script>
(() => {
    const box = document.currentScript.previousElementSibling;
    const doctor = box.querySelector('[name=doctor_id]'), date = box.querySelector('[name=visit_date]'), time = box.querySelector('[name=visit_time]');
    let request = 0;
    async function load() {
        const mine = ++request, wanted = time.value || box.dataset.time;
        time.innerHTML = '<option value="">Memuat…</option>';
        let text = 'Gagal memuat jam', slots = [];
        try {
            const q = new URLSearchParams({ doctor_id: doctor.value, date: date.value });
            if (box.dataset.ignore) q.set('ignore', box.dataset.ignore);
            const r = await fetch(box.dataset.url + '?' + q, { headers: { Accept: 'application/json' } });
            if (r.ok) {
                slots = (await r.json()).slots;
                text = !slots.length ? 'Dokter tidak praktik' : slots.some(s => s.available) ? 'Pilih jam' : 'Semua jam penuh / lewat';
            }
        } catch (e) {}
        if (mine !== request) return; // sudah ada pilihan tanggal yang lebih baru
        time.replaceChildren(new Option(text, ''), ...slots.map(s => {
            const o = new Option(`${s.time} (${s.available ? 'sisa ' + s.left : s.past ? 'lewat' : 'penuh'})`, s.time);
            o.disabled = !s.available;
            o.selected = s.available && s.time === wanted;
            return o;
        }));
    }
    date.addEventListener('change', load);
    doctor.addEventListener('change', load);
    load();
})();
</script>
