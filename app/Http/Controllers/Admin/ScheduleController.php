<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DoctorSchedule;
use App\Models\ScheduleOverride;
use App\Services\ClinicSchedule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Admin mengatur jadwal praktik dokter: jadwal mingguan dan perubahan tanggal tertentu */
class ScheduleController extends Controller
{
    public function __construct(private ClinicSchedule $schedule) {}

    public function index(Request $request): View
    {
        $doctors = $this->schedule->doctors();
        $doctor = $doctors->firstWhere('id', $request->integer('doctor_id')) ?? $doctors->first();
        abort_unless($doctor, 404, 'Belum ada akun dokter.');

        return view('admin.schedule.index', [
            'doctors' => $doctors,
            'doctor' => $doctor,
            'weekly' => $this->schedule->weekly($doctor->id),
            'overrides' => ScheduleOverride::where('doctor_id', $doctor->id)
                ->whereDate('date', '>=', now()->toDateString())->orderBy('date')->get(),
            'affected' => $this->schedule->affected($doctor->id),
        ]);
    }

    public function updateWeekly(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'doctor_id' => $this->doctorRule(),
            'days' => ['required', 'array:0,1,2,3,4,5,6', 'size:7'],
        ] + $this->hourRules('days.*.'), $this->messages());

        $errors = [];
        foreach ($data['days'] as $day => $h) {
            if (! empty($h['is_open']) && $e = ClinicSchedule::hoursError($h)) {
                $errors["days.$day"] = ClinicSchedule::DAYS[$day] . ': ' . $e;
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($data) {
            foreach ($data['days'] as $day => $h) {
                DoctorSchedule::updateOrCreate(
                    ['doctor_id' => $data['doctor_id'], 'day_of_week' => $day],
                    $this->hourValues($h)
                );
            }
        });

        return $this->done((int) $data['doctor_id'], 'Jadwal mingguan disimpan.');
    }

    public function storeOverride(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'doctor_id' => $this->doctorRule(),
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:150'],
        ] + $this->hourRules(), $this->messages());

        if (! empty($data['is_open']) && $e = ClinicSchedule::hoursError($data)) {
            throw ValidationException::withMessages(['override' => $e]);
        }
        ScheduleOverride::updateOrCreate(
            ['doctor_id' => $data['doctor_id'], 'date' => $data['date']],
            $this->hourValues($data) + ['note' => $data['note'] ?? null]
        );

        return $this->done((int) $data['doctor_id'], 'Perubahan jadwal ' . Carbon::parse($data['date'])->translatedFormat('l, d F Y') . ' disimpan.');
    }

    public function destroyOverride(ScheduleOverride $override): RedirectResponse
    {
        $override->delete();

        return $this->done($override->doctor_id, 'Perubahan jadwal dihapus; tanggal tersebut kembali mengikuti jadwal mingguan.');
    }

    /** JSON slot untuk formulir admin */
    public function slots(Request $request): JsonResponse
    {
        $data = $request->validate([
            'doctor_id' => $this->doctorRule(),
            'date' => ['required', 'date_format:Y-m-d'],
            'ignore' => ['nullable', 'integer'],
        ]);

        return response()->json(['slots' => $this->schedule->slots(
            (int) $data['doctor_id'], Carbon::parse($data['date']), true, isset($data['ignore']) ? (int) $data['ignore'] : null
        )]);
    }

    private function done(int $doctorId, string $message): RedirectResponse
    {
        $n = $this->schedule->affected($doctorId)->count();

        return redirect()->route('admin.schedule.index', ['doctor_id' => $doctorId])
            ->with('success', $message . ($n ? " Ada $n pasien yang perlu dipindahkan jadwalnya." : ''));
    }

    private function doctorRule(): array
    {
        return ['required', 'integer', Rule::exists('users', 'id')->where('role', 'dokter')->where('is_active', true)];
    }

    private function hourRules(string $prefix = ''): array
    {
        return [
            $prefix . 'is_open' => ['nullable', 'boolean'],
            $prefix . 'open' => ['nullable', 'date_format:H:i'],
            $prefix . 'close' => ['nullable', 'date_format:H:i'],
            $prefix . 'break_start' => ['nullable', 'date_format:H:i'],
            $prefix . 'break_end' => ['nullable', 'date_format:H:i'],
            $prefix . 'capacity' => ['required', 'integer', 'between:1,9'],
        ];
    }

    private function messages(): array
    {
        return [
            'days.*.capacity.*' => 'Kuota per slot harus 1 sampai 9 pasien.',
            'capacity.*' => 'Kuota per slot harus 1 sampai 9 pasien.',
            'date.after_or_equal' => 'Tanggal tidak boleh sebelum hari ini.',
        ];
    }

    private function hourValues(array $h): array
    {
        return [
            'is_open' => ! empty($h['is_open']),
            'open' => $h['open'] ?? null,
            'close' => $h['close'] ?? null,
            'break_start' => $h['break_start'] ?? null,
            'break_end' => $h['break_end'] ?? null,
            'capacity' => $h['capacity'],
        ];
    }
}
