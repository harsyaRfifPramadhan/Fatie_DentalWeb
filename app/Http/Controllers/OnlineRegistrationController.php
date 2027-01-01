<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\Registration;
use App\Models\TrainingData;
use App\Models\User;
use App\Services\ClinicSchedule;
use App\Services\NaiveBayesClassifier;
use App\Services\OnlineRegistrationGuard as Guard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pendaftaran online oleh pasien (halaman publik /daftar).
 * Lapisan anti-spam: rate limit IP (route), honeypot, waktu pengisian minimum, captcha hitungan,
 * validasi nomor HP, batas jadwal & kuota slot, cek duplikat per nomor/IP, konfirmasi admin.
 */
class OnlineRegistrationController extends Controller
{
    public function __construct(private Guard $guard, private ClinicSchedule $schedule) {}

    public function create(Request $request): View
    {
        abort_unless(config('clinic.online.enabled'), 404);

        [$a, $b] = [random_int(1, 9), random_int(1, 9)];
        $request->session()->put('reg_captcha', $a + $b);
        $request->session()->put('reg_form_at', now()->timestamp);

        $doctor = $this->doctor(old('doctor_id'));
        $date = rescue(fn () => Carbon::parse(old('visit_date'))->startOfDay(), null, false);
        $date = old('visit_date') && $date ? $date : $this->firstOpenDate($doctor);

        return view('register.create', [
            'captcha' => "$a + $b",
            'date' => $date,
            'doctors' => $this->schedule->doctors(),
            'doctor' => $doctor,
            'hours' => $this->schedule->hoursLabel(),
            'capacity' => $this->schedule->hoursFor($doctor?->id, $date)?->capacity ?? config('clinic.online.slot_capacity'),
            'slots' => $this->schedule->slots($doctor?->id, $date),
            'minDate' => now()->toDateString(),
            'maxDate' => now()->addDays(config('clinic.online.max_days_ahead'))->toDateString(),
        ]);
    }

    /** JSON slot jam untuk tanggal tertentu (dipanggil form via fetch) */
    public function slots(Request $request): JsonResponse
    {
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'doctor_id' => ['nullable', 'integer']]);
        $date = Carbon::parse($request->query('date', now()->toDateString()))->startOfDay();
        $doctor = $this->doctor($request->query('doctor_id'));
        $tooFar = $date->gt(now()->addDays(config('clinic.online.max_days_ahead'))) || $date->lt(now()->startOfDay());

        return response()->json([
            'open' => ! $tooFar && $this->schedule->hoursFor($doctor?->id, $date) !== null,
            'slots' => $tooFar ? [] : $this->schedule->slots($doctor?->id, $date),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('clinic.online.enabled'), 404);
        $cfg = config('clinic.online');

        // --- Honeypot & time-trap: bot biasanya mengisi semua field dan submit seketika ---
        $startedAt = (int) $request->session()->pull('reg_form_at', 0);
        if ($request->filled('website') || ! $startedAt || now()->timestamp - $startedAt < $cfg['min_fill_seconds']) {
            Log::warning('Pendaftaran online ditolak (bot)', ['ip' => $request->ip()]);
            throw ValidationException::withMessages(['form' => 'Pendaftaran gagal diproses. Mohon isi formulir kembali dengan benar.']);
        }

        $expectedCaptcha = (int) $request->session()->pull('reg_captcha'); // sekali pakai

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:3', 'max:100', "regex:/^[\pL\s.'-]+$/u"],
            'phone' => ['required', 'string', 'max:20'],
            'doctor_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'dokter')->where('is_active', true)],
            'visit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:' . now()->addDays($cfg['max_days_ahead'])->toDateString()],
            'visit_time' => ['required', 'date_format:H:i'],
            'complaint' => ['required', 'string', 'min:10', 'max:500', 'not_regex:/(https?:\/\/|www\.|<[^>]+>)/i'],
            'captcha' => ['required', 'integer'],
            'agree' => ['accepted'],
        ], [
            'name.regex' => 'Nama hanya boleh berisi huruf, spasi, titik, petik, dan strip.',
            'visit_date.before_or_equal' => 'Pendaftaran online maksimal ' . $cfg['max_days_ahead'] . ' hari ke depan.',
            'visit_date.after_or_equal' => 'Tanggal kedatangan tidak boleh sebelum hari ini.',
            'complaint.min' => 'Keluhan terlalu singkat, mohon ceritakan lebih jelas (minimal 10 karakter).',
            'complaint.not_regex' => 'Keluhan tidak boleh berisi tautan atau kode HTML.',
            'agree.accepted' => 'Anda harus menyetujui ketentuan pendaftaran.',
        ]);

        // Aturan tambahan dijalankan bersamaan agar semua kesalahan tampil sekaligus
        $validator->after(function ($v) use ($request, $expectedCaptcha) {
            $in = $request->all();
            if (! $v->errors()->has('captcha') && (int) ($in['captcha'] ?? -1) !== $expectedCaptcha) {
                $v->errors()->add('captcha', 'Jawaban hitungan salah. Silakan coba lagi.');
            }
            $phone = Guard::normalizePhone((string) ($in['phone'] ?? ''));
            $phoneOk = ! $v->errors()->has('phone') && Guard::isValidMobile($phone);
            if (! $v->errors()->has('phone') && ! $phoneOk) {
                $v->errors()->add('phone', 'Masukkan nomor HP/WhatsApp yang valid, contoh 0812-3456-7890.');
            }
            if ($v->errors()->has('doctor_id') || $v->errors()->has('visit_date') || $v->errors()->has('visit_time')) {
                return;
            }
            $date = Carbon::parse($in['visit_date'])->startOfDay();
            $doctorId = $this->doctor($in['doctor_id'] ?? null)?->id;
            // Cek duplikat/spam dulu: pesannya lebih jelas daripada "slot penuh"
            if ($phoneOk && ($reason = $this->guard->spamReason($phone, $date, $request->ip()))) {
                $v->errors()->add('phone', $reason);
            } elseif (! $this->schedule->hoursFor($doctorId, $date)) {
                $v->errors()->add('visit_date', 'Dokter tidak praktik pada tanggal tersebut. Jadwal: ' . $this->schedule->hoursLabel() . '.');
            } elseif (! $this->schedule->isSlotAvailable($doctorId, $date, $in['visit_time'])) {
                $v->errors()->add('visit_time', 'Jam tersebut sudah penuh atau tidak tersedia. Pilih jam lain.');
            }
        });

        $data = $validator->validate();
        $phone = Guard::normalizePhone($data['phone']);
        $date = Carbon::parse($data['visit_date'])->startOfDay();
        $doctor = $this->doctor($data['doctor_id'] ?? null);

        // Naive Bayes: preprocessing → probabilitas → diagnosa awal
        $result = (new NaiveBayesClassifier())->train(TrainingData::all())->classify($data['complaint']);
        $name = preg_replace('/\s+/', ' ', trim($data['name']));

        $registration = DB::transaction(function () use ($data, $date, $doctor, $phone, $name, $result, $request) {
            $this->schedule->reserve($doctor->id, $date, $data['visit_time']);

            $patient = Patient::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get()
                ->first(fn ($p) => Guard::normalizePhone($p->phone) === $phone)
                ?? Patient::create(['name' => $name, 'phone' => $phone]);

            return Registration::create([
                'patient_id' => $patient->id,
                'doctor_id' => $doctor->id,
                'source' => 'online',
                'booking_code' => Guard::makeBookingCode($date),
                'phone_normalized' => $phone,
                'ip_address' => $request->ip(),
                'visit_date' => $date->toDateString(),
                'visit_time' => $data['visit_time'],
                'complaint' => $data['complaint'],
                'complaint_clean' => $result['clean'],
                'predicted_diagnosis' => $result['diagnosis'],
                'confidence' => $result['confidence'],
                'status' => 'menunggu',
                'verified_at' => null, // menunggu konfirmasi admin
            ]);
        });

        return redirect()->route('register.success')->with('booking_id', $registration->id);
    }

    public function success(Request $request): View|RedirectResponse
    {
        $id = $request->session()->get('booking_id');
        if (! $id || ! ($reg = Registration::with('patient', 'doctor')->find($id))) {
            return redirect()->route('register.create');
        }
        $request->session()->keep('booking_id'); // tetap tampil bila halaman di-refresh sekali

        return view('register.success', ['reg' => $reg]);
    }

    /** Halaman publik: pasien mengecek status & nomor antrean memakai kode booking */
    public function check(Request $request): View
    {
        $code = strtoupper(trim((string) $request->string('kode')));
        $reg = $code === '' ? null : Registration::with('patient', 'doctor')->where('booking_code', $code)->first();

        // Yang dipanggil lebih dulu: sudah hadir dan nomornya lebih awal
        $ahead = $reg && $reg->isVerified() && $reg->visit_date->isToday() && in_array($reg->status, [Registration::WAITING, Registration::PRESENT], true)
            ? Registration::where('doctor_id', $reg->doctor_id)->whereDate('visit_date', $reg->visit_date->toDateString())
                ->where('status', Registration::PRESENT)->where('queue_number', '<', $reg->queue_number)->count()
            : null;

        return view('register.check', ['code' => $code, 'reg' => $reg, 'ahead' => $ahead]);
    }

    /** Dokter pilihan pasien; bila kosong dipakai dokter pertama */
    private function doctor(mixed $id): ?User
    {
        $doctors = $this->schedule->doctors();

        return $doctors->firstWhere('id', (int) $id) ?? $doctors->first();
    }

    private function firstOpenDate(?User $doctor): Carbon
    {
        $d = now()->startOfDay();
        for ($i = 0; $i <= config('clinic.online.max_days_ahead'); $i++) {
            $c = $d->copy()->addDays($i);
            if (collect($this->schedule->slots($doctor?->id, $c))->contains('available', true)) {
                return $c;
            }
        }

        return $d;
    }
}
