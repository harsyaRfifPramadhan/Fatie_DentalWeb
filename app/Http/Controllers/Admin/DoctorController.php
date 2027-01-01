<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Models\User;
use App\Services\ClinicSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin mengelola akun dokter. Akun tidak dihapus, hanya dinonaktifkan, agar rekam medis lama tetap utuh. */
class DoctorController extends Controller
{
    public function index(): View
    {
        return view('admin.doctors.index', [
            'doctors' => User::where('role', 'dokter')->orderByDesc('is_active')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.doctors.form', ['doctor' => new User()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $doctor = User::create($this->validated($request) + ['role' => 'dokter']);

        return redirect()->route('admin.schedule.index', ['doctor_id' => $doctor->id])
            ->with('success', "Akun {$doctor->name} dibuat. Periksa jadwal praktiknya di bawah; pasien sudah bisa memilih dokter ini.");
    }

    public function edit(User $doctor): View
    {
        $this->onlyDoctor($doctor);

        return view('admin.doctors.form', ['doctor' => $doctor]);
    }

    public function update(Request $request, User $doctor): RedirectResponse
    {
        $this->onlyDoctor($doctor);
        $data = $this->validated($request, $doctor);
        $doctor->update($data);
        if (isset($data['password'])) {
            $this->signOut($doctor);
        }

        return redirect()->route('admin.doctors.index')->with('success', "Akun {$doctor->name} diperbarui.");
    }

    public function toggle(ClinicSchedule $schedule, User $doctor): RedirectResponse
    {
        $this->onlyDoctor($doctor);

        $error = DB::transaction(function () use ($schedule, $doctor) {
            $schedule->lockDoctor($doctor->id);
            $doctor->refresh();
            if ($doctor->is_active) {
                if ($schedule->doctors()->count() < 2) {
                    return 'Minimal harus ada satu dokter aktif.';
                }
                $upcoming = Registration::where('doctor_id', $doctor->id)->whereIn('status', Registration::ACTIVE)
                    ->whereDate('visit_date', '>=', now()->toDateString())->orderBy('visit_date')->get();
                if ($upcoming->isNotEmpty()) {
                    return "{$doctor->name} masih memiliki {$upcoming->count()} pasien mendatang (terdekat "
                        . $upcoming->first()->visit_date->translatedFormat('d M Y') . '). Pindahkan atau batalkan dulu di menu Pendaftaran Pasien.';
                }
                $this->signOut($doctor);
            }
            $doctor->update(['is_active' => ! $doctor->is_active]);

            return null;
        });

        return $error
            ? back()->with('error', $error)
            : back()->with('success', "Akun {$doctor->name} " . ($doctor->is_active ? 'diaktifkan kembali.' : 'dinonaktifkan.'));
    }

    private function onlyDoctor(User $user): void
    {
        abort_unless($user->role === 'dokter', 404);
    }

    private function signOut(User $doctor): void
    {
        DB::table('sessions')->where('user_id', $doctor->id)->delete();
    }

    private function validated(Request $request, ?User $doctor = null): array
    {
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users')->ignore($doctor)],
            'password' => [$doctor ? 'nullable' : 'required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf, angka, titik, strip, dan garis bawah.',
        ], ['name' => 'nama dokter', 'username' => 'username', 'password' => 'password']);

        return array_filter($data, fn ($v) => $v !== null);
    }
}
