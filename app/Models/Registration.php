<?php

namespace App\Models;

use App\Services\ClinicSchedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Registration extends Model
{
    // Alur: menunggu (belum di-ACC → terjadwal) → hadir → diperiksa → selesai, atau tidak_hadir
    public const WAITING = 'menunggu';
    public const PRESENT = 'hadir';
    public const IN_ROOM = 'diperiksa';
    public const DONE = 'selesai';
    public const NO_SHOW = 'tidak_hadir';
    public const ACTIVE = [self::WAITING, self::PRESENT, self::IN_ROOM];

    protected $fillable = [
        'patient_id', 'doctor_id', 'queue_number', 'checked_in_at', 'called_at', 'admin_id', 'source', 'booking_code', 'phone_normalized', 'ip_address',
        'verified_at', 'verified_by', 'visit_date', 'visit_time', 'complaint', 'complaint_clean',
        'predicted_diagnosis', 'confidence', 'status',
    ];

    protected $casts = [
        'visit_date' => 'date',
        'confidence' => 'float',
        'verified_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'called_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function medicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class);
    }

    public function getTimeLabelAttribute(): string
    {
        return substr((string) $this->visit_time, 0, 5);
    }

    public function isDone(): bool
    {
        return $this->status === 'selesai';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::DONE => 'Selesai',
            self::PRESENT => 'Hadir',
            self::IN_ROOM => 'Diperiksa',
            self::NO_SHOW => 'Tidak Hadir',
            default => $this->isVerified() ? 'Terjadwal' : 'Menunggu ACC',
        };
    }

    /** ACC admin: tandai terkonfirmasi dan terbitkan nomor antrean */
    public function approve(int $adminId): void
    {
        DB::transaction(function () use ($adminId) {
            app(ClinicSchedule::class)->lockDoctor($this->doctor_id);
            $this->refresh();
            if (! $this->isVerified()) {
                $this->update(['verified_at' => now(), 'verified_by' => $adminId, 'queue_number' => $this->nextQueueNumber()]);
            }
        });
    }

    /** Nomor mengikuti jam kunjungan, bukan urutan ACC: pasien kedua pukul 09:30 = 0930-2 */
    public function nextQueueNumber(): string
    {
        $slot = str_replace(':', '', $this->time_label);
        $last = static::where('doctor_id', $this->doctor_id)
            ->whereDate('visit_date', $this->visit_date->toDateString())
            ->where('queue_number', 'like', $slot . '-%')
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->id))
            ->pluck('queue_number')->max(fn ($n) => (int) substr($n, 5));

        return $slot . '-' . ((int) $last + 1);
    }

    public function isOnline(): bool
    {
        return $this->source === 'online';
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    /** Tautan WhatsApp ke pasien: minta konfirmasi sebelum ACC, kirim nomor antrean sesudahnya */
    public function getPatientWhatsappUrlAttribute(): string
    {
        $d = preg_replace('/\D+/', '', (string) ($this->phone_normalized ?: $this->patient?->phone));
        $d = str_starts_with($d, '0') ? '62' . substr($d, 1) : $d;
        $when = $this->visit_date?->translatedFormat('l, d F Y') . " pukul {$this->time_label} WIB";
        $code = $this->booking_code ? " (kode {$this->booking_code})" : '';
        $msg = "Halo {$this->patient?->name}, kami dari " . config('clinic.name') . '. ';
        $msg .= $this->isVerified()
            ? "Jadwal Anda sudah dikonfirmasi: $when$code. Nomor antrean Anda {$this->queue_number}. Mohon datang 10 menit lebih awal."
                . ($this->booking_code ? ' Cek status antrean: ' . route('queue.check', ['kode' => $this->booking_code]) : '')
            : "Mohon konfirmasi kunjungan Anda pada $when$code. Balas YA untuk konfirmasi. Terima kasih.";

        return 'https://wa.me/' . $d . '?text=' . rawurlencode($msg);
    }
}
