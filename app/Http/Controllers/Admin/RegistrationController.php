<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Registration;
use App\Models\TrainingData;
use App\Services\ClinicSchedule;
use App\Services\NaiveBayesClassifier;
use App\Services\OnlineRegistrationGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function __construct(private ClinicSchedule $schedule) {}

    public function index(Request $request): View
    {
        $date = $request->query('date', now()->toDateString());
        $pending = $request->boolean('pending');

        // Pendaftaran online yang belum dikonfirmasi admin (semua tanggal mendatang)
        $pendingQuery = fn () => Registration::where('source', 'online')->whereNull('verified_at')
            ->where('status', 'menunggu')->whereDate('visit_date', '>=', now()->toDateString());

        $registrations = ($pending ? $pendingQuery()->orderBy('visit_date') : Registration::whereDate('visit_date', $date))
            ->with('patient', 'medicalRecord', 'doctor')
            ->orderBy('visit_time')->orderBy('queue_number')
            ->get();

        return view('admin.registrations.index', [
            'registrations' => $registrations,
            'date' => $date,
            'pending' => $pending,
            'pendingCount' => $pendingQuery()->count(),
        ]);
    }

    public function create(): View
    {
        return view('admin.registrations.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'complaint' => ['required', 'string', 'min:5', 'max:1000'],
        ] + $this->scheduleRules(), [
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka, +, - dan spasi.',
            'visit_date.after_or_equal' => 'Tanggal kedatangan tidak boleh sebelum hari ini.',
            'complaint.min' => 'Keluhan terlalu singkat, mohon ditulis lebih jelas.',
        ]);

        // 1) Preprocessing + 2) hitung probabilitas Naive Bayes + 3) ambil nilai tertinggi
        $classifier = (new NaiveBayesClassifier())->train(TrainingData::all());
        $result = $classifier->classify($data['complaint']);

        // 4) simpan ke database
        $adminId = $request->user()->id;

        DB::transaction(function () use ($data, $result, $adminId) {
            $date = Carbon::parse($data['visit_date']);
            $this->schedule->reserve((int) $data['doctor_id'], $date, $data['visit_time'], true);

            $patient = Patient::firstOrCreate(
                ['name' => $data['name'], 'phone' => $data['phone']]
            );

            $registration = new Registration([
                'patient_id' => $patient->id,
                'doctor_id' => $data['doctor_id'],
                'booking_code' => OnlineRegistrationGuard::makeBookingCode($date),
                'admin_id' => $adminId,
                'source' => 'admin',
                'phone_normalized' => OnlineRegistrationGuard::normalizePhone($data['phone']),
                'verified_at' => now(),
                'verified_by' => $adminId,
                'visit_date' => $data['visit_date'],
                'visit_time' => $data['visit_time'],
                'complaint' => $data['complaint'],
                'complaint_clean' => $result['clean'],
                'predicted_diagnosis' => $result['diagnosis'],
                'confidence' => $result['confidence'],
                'status' => Registration::WAITING,
            ]);
            $registration->queue_number = $registration->nextQueueNumber();
            $registration->save();
        });

        return redirect()
            ->route('admin.registrations.index', ['date' => $data['visit_date']])
            ->with('success', 'Pendaftaran dan Klasifikasi Berhasil');
    }

    /** ACC pendaftaran online: nomor antrean terbit, admin tinggal mengirimkannya via WhatsApp */
    public function confirm(Request $request, Registration $registration): RedirectResponse
    {
        $registration->approve($request->user()->id);

        return back()
            ->with('success', "{$registration->patient->name} di-ACC. Nomor antrean: {$registration->queue_number}.")
            ->with('wa_url', $registration->patient_whatsapp_url);
    }

    /** Hari kunjungan: tandai pasien hadir / tidak hadir, atau kembalikan bila salah klik */
    public function status(Request $request, Registration $registration): RedirectResponse
    {
        $to = $request->validate([
            'status' => ['required', Rule::in([Registration::WAITING, Registration::PRESENT, Registration::NO_SHOW])],
        ])['status'];

        if (! $registration->isVerified() || $registration->visit_date->isFuture()
            || ! in_array($registration->status, [Registration::WAITING, Registration::PRESENT, Registration::NO_SHOW], true)) {
            return back()->with('error', 'Status kehadiran hanya bisa diubah pada hari kunjungan, setelah di-ACC dan sebelum diperiksa.');
        }
        $registration->update(['status' => $to, 'checked_in_at' => $to === Registration::PRESENT ? now() : null]);

        return back()->with('success', "{$registration->patient->name} ({$registration->queue_number}): {$registration->status_label}.");
    }

    public function editSchedule(Registration $registration): View|RedirectResponse
    {
        if (! $this->movable($registration)) {
            return $this->notMovable();
        }

        return view('admin.registrations.reschedule', ['reg' => $registration->load('patient', 'doctor')]);
    }

    /** Pindahkan jadwal; nomor antrean baru terbit bila sudah di-ACC */
    public function updateSchedule(Request $request, Registration $registration): RedirectResponse
    {
        if (! $this->movable($registration)) {
            return $this->notMovable();
        }
        $data = $request->validate($this->scheduleRules());

        DB::transaction(function () use ($registration, $data) {
            $this->schedule->reserve((int) $data['doctor_id'], Carbon::parse($data['visit_date']), $data['visit_time'], true, $registration->id);
            $registration->fill($data + ['status' => Registration::WAITING, 'checked_in_at' => null]);
            $registration->queue_number = $registration->isVerified() ? $registration->nextQueueNumber() : null;
            $registration->save();
        });

        return redirect()->route('admin.registrations.index', ['date' => $data['visit_date']])
            ->with('success', "Jadwal {$registration->patient->name} dipindahkan. Beri tahu pasien via WhatsApp.")
            ->with('wa_url', $registration->patient_whatsapp_url);
    }

    private function movable(Registration $r): bool
    {
        return in_array($r->status, [Registration::WAITING, Registration::NO_SHOW], true);
    }

    private function notMovable(): RedirectResponse
    {
        return redirect()->route('admin.registrations.index')->with('error', 'Jadwal pasien yang sudah hadir atau diperiksa tidak dapat dipindahkan.');
    }

    private function scheduleRules(): array
    {
        return [
            'doctor_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'dokter')->where('is_active', true)],
            'visit_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'visit_time' => ['required', 'date_format:H:i'],
        ];
    }

    /** Batalkan pendaftaran yang belum diperiksa */
    public function destroy(Registration $registration): RedirectResponse
    {
        if (in_array($registration->status, [Registration::DONE, Registration::IN_ROOM], true)) {
            return back()->with('error', 'Pendaftaran yang sedang atau sudah diperiksa tidak dapat dihapus.');
        }
        $registration->delete();

        return back()->with('success', 'Pendaftaran dibatalkan.');
    }
}
