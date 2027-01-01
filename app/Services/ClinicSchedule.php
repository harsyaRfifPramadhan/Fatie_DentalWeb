<?php

namespace App\Services;

use App\Models\DoctorSchedule;
use App\Models\Registration;
use App\Models\ScheduleOverride;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Jadwal praktik per dokter dan ketersediaan slot.
 * Urutan prioritas: perubahan tanggal tertentu → jadwal mingguan → bawaan config/clinic.php.
 */
class ClinicSchedule
{
    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 0 => 'Minggu'];

    public function doctors(): Collection
    {
        return User::where('role', 'dokter')->where('is_active', true)->orderBy('id')->get();
    }

    /** Jadwal 7 hari milik dokter, dikunci dengan nomor hari */
    public function weekly(?int $doctorId): Collection
    {
        $cfg = config('clinic.online');
        $saved = DoctorSchedule::where('doctor_id', $doctorId)->get()->keyBy('day_of_week');

        return collect(self::DAYS)->map(fn ($name, $day) => $saved[$day] ?? new DoctorSchedule([
            'doctor_id' => $doctorId,
            'day_of_week' => $day,
            'is_open' => ! in_array($day, $cfg['closed_days'], true),
            'open' => $cfg['open'],
            'close' => $cfg['close'],
            'capacity' => $cfg['slot_capacity'],
        ]));
    }

    /** Jam praktik pada satu tanggal; null bila tutup */
    public function hoursFor(?int $doctorId, Carbon $date): DoctorSchedule|ScheduleOverride|null
    {
        if (! $doctorId) {
            return null;
        }
        $hours = ScheduleOverride::where('doctor_id', $doctorId)->whereDate('date', $date->toDateString())->first()
            ?? $this->weekly($doctorId)[$date->dayOfWeek];

        return $hours->is_open ? $hours : null;
    }

    /**
     * Semua slot pada satu tanggal beserta sisa kuota.
     * Admin boleh memakai slot yang sedang berjalan (pasien datang langsung); pasien online wajib memesan lebih awal.
     */
    public function slots(?int $doctorId, Carbon $date, bool $forAdmin = false, ?int $ignoreId = null): array
    {
        if (! $hours = $this->hoursFor($doctorId, $date)) {
            return [];
        }
        $minutes = config('clinic.online.slot_minutes');
        $booked = $this->bookedOn($doctorId, $date, $ignoreId);

        $slots = [];
        $t = $date->copy()->setTimeFromTimeString($hours->open);
        $close = $date->copy()->setTimeFromTimeString($hours->close);
        for (; $t->copy()->addMinutes($minutes)->lte($close); $t->addMinutes($minutes)) {
            $time = $t->format('H:i');
            $end = $t->copy()->addMinutes($minutes);
            if ($hours->break_start && $time < $hours->break_end && $end->format('H:i') > $hours->break_start) {
                continue; // jam istirahat
            }
            $left = max(0, $hours->capacity - ($booked[$time] ?? 0));
            $past = $forAdmin ? $end->lte(now()) : $t->lte(now()->addMinutes(config('clinic.online.min_lead_minutes')));
            $slots[] = ['time' => $time, 'left' => $left, 'past' => $past, 'available' => $left > 0 && ! $past];
        }

        return $slots;
    }

    public function isSlotAvailable(?int $doctorId, Carbon $date, string $time, bool $forAdmin = false, ?int $ignoreId = null): bool
    {
        return collect($this->slots($doctorId, $date, $forAdmin, $ignoreId))
            ->contains(fn ($s) => $s['time'] === $time && $s['available']);
    }

    /**
     * Panggil di dalam transaksi sebelum menyimpan jadwal pasien: mengunci baris dokter
     * agar dua pendaftaran bersamaan tidak melampaui kuota.
     */
    public function reserve(int $doctorId, Carbon $date, string $time, bool $forAdmin = false, ?int $ignoreId = null): void
    {
        $doctor = $this->lockDoctor($doctorId);
        if (! $doctor?->is_active || ! $this->isSlotAvailable($doctorId, $date, $time, $forAdmin, $ignoreId)) {
            throw ValidationException::withMessages(['visit_time' => 'Jam tersebut sudah penuh atau tidak tersedia. Pilih jam lain.']);
        }
    }

    public function lockDoctor(?int $doctorId): ?User
    {
        return User::whereKey($doctorId)->lockForUpdate()->first();
    }

    /** Pasien mendatang yang tidak lagi cocok dengan jadwal (tutup, di luar jam, atau kuota dikurangi) */
    public function affected(int $doctorId): Collection
    {
        return Registration::with('patient')->where('doctor_id', $doctorId)
            ->where('status', Registration::WAITING)
            ->whereDate('visit_date', '>=', now()->toDateString())
            ->orderBy('visit_date')->orderBy('visit_time')->orderBy('id')->get()
            ->groupBy(fn ($r) => $r->visit_date->toDateString())
            ->flatMap(function ($rows, $day) use ($doctorId) {
                $date = Carbon::parse($day);
                $times = array_column($this->slots($doctorId, $date), 'time');
                $capacity = $this->hoursFor($doctorId, $date)?->capacity ?? 0;

                return $rows->groupBy('time_label')->flatMap(
                    fn ($same, $time) => in_array($time, $times, true) ? $same->slice($capacity) : $same
                );
            })->values();
    }

    /** Pesan kesalahan bila jam tidak masuk akal, null bila valid */
    public static function hoursError(array $h): ?string
    {
        if (empty($h['open']) || empty($h['close'])) {
            return 'Jam buka dan jam tutup wajib diisi.';
        }
        $minutes = config('clinic.online.slot_minutes');
        if (Carbon::parse($h['open'])->addMinutes($minutes)->gt(Carbon::parse($h['close']))) {
            return "Jam tutup harus minimal $minutes menit setelah jam buka.";
        }
        $start = $h['break_start'] ?? null;
        $end = $h['break_end'] ?? null;
        if ((bool) $start !== (bool) $end) {
            return 'Jam istirahat harus diisi mulai dan selesainya, atau kosongkan keduanya.';
        }
        if ($start && ($start >= $end || $start < $h['open'] || $end > $h['close'])) {
            return 'Jam istirahat harus berada di antara jam buka dan jam tutup.';
        }

        return null;
    }

    /** Teks jam operasional untuk website, mis. "Senin – Jumat, 09:00 – 21:00 WIB · Sabtu, 09:00 – 15:00 WIB" */
    public function hoursLabel(): string
    {
        $weeks = $this->doctors()->map(fn ($d) => $this->weekly($d->id));
        $groups = [];
        foreach (self::DAYS as $day => $name) {
            $open = $weeks->map(fn ($w) => $w[$day])->where('is_open', true);
            $hours = $open->isEmpty() ? null : $open->min('open') . ' – ' . $open->max('close');
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['hours'] === $hours) {
                $groups[$last]['to'] = $name;
            } else {
                $groups[] = ['from' => $name, 'to' => $name, 'hours' => $hours];
            }
        }
        $label = collect($groups)->whereNotNull('hours')
            ->map(fn ($g) => ($g['from'] === $g['to'] ? $g['from'] : "{$g['from']} – {$g['to']}") . ", {$g['hours']} WIB")
            ->implode(' · ');

        return $label ?: 'Hubungi klinik untuk jadwal praktik';
    }

    /** Jumlah pasien per jam; yang tidak hadir tidak memakan kuota */
    private function bookedOn(int $doctorId, Carbon $date, ?int $ignoreId): array
    {
        return Registration::where('doctor_id', $doctorId)
            ->whereDate('visit_date', $date->toDateString())
            ->where('status', '!=', Registration::NO_SHOW)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'visit_time'])->countBy('time_label')->all();
    }
}
