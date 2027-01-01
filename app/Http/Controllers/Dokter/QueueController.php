<?php

namespace App\Http\Controllers\Dokter;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Use case dokter: Melihat daftar antrean pasien + hasil prediksi diagnosa (Naive Bayes) */
class QueueController extends Controller
{
    public function index(Request $request): View
    {
        $date = $request->query('date', now()->toDateString());

        // Urutan: sedang diperiksa, sudah hadir (urut jam), terjadwal, lalu yang sudah lewat
        $order = array_flip([Registration::IN_ROOM, Registration::PRESENT, Registration::WAITING, Registration::NO_SHOW, Registration::DONE]);
        $queue = Registration::with('patient', 'medicalRecord')
            ->whereDate('visit_date', $date)
            ->where(fn ($q) => $q->where('doctor_id', $request->user()->id)->orWhereNull('doctor_id'))
            ->whereNotNull('verified_at') // hanya yang sudah di-ACC admin
            ->get()
            ->sortBy(fn ($r) => [$order[$r->status] ?? 9, $r->time_label, $r->queue_number])
            ->values();

        return view('dokter.queue', [
            'date' => $date,
            'queue' => $queue,
            'presentCount' => $queue->where('status', Registration::PRESENT)->count(),
            'doneCount' => $queue->where('status', Registration::DONE)->count(),
            'next' => $queue->firstWhere('status', Registration::PRESENT),
        ]);
    }

    /** Panggil pasien yang sudah hadir lalu buka halaman periksa */
    public function call(Registration $registration): RedirectResponse
    {
        if ($registration->status !== Registration::PRESENT) {
            return back()->with('error', 'Pasien belum ditandai hadir oleh admin.');
        }
        $registration->update(['status' => Registration::IN_ROOM, 'called_at' => now()]);

        return redirect()->route('dokter.examine', $registration);
    }
}
