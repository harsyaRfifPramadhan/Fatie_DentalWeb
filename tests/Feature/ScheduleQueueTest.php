<?php

namespace Tests\Feature;

use App\Models\DoctorSchedule;
use App\Models\Patient;
use App\Models\Registration;
use App\Models\ScheduleOverride;
use App\Models\User;
use App\Services\ClinicSchedule;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ScheduleQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $doctor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-04 08:00', 'Asia/Jakarta')); // Senin
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('role', 'admin')->first();
        $this->doctor = User::where('role', 'dokter')->first();
    }

    private function reg(array $attr = []): Registration
    {
        return Registration::create($attr + [
            'patient_id' => Patient::create(['name' => 'Budi Santoso', 'phone' => '081234567890'])->id,
            'doctor_id' => $this->doctor->id, 'source' => 'online', 'booking_code' => strtoupper('FDC-' . uniqid()),
            'phone_normalized' => '081234567890', 'visit_date' => '2027-01-04', 'visit_time' => '09:30',
            'complaint' => 'gigi berlubang ngilu', 'status' => 'menunggu',
        ]);
    }

    private function times(string $date, bool $forAdmin = false): array
    {
        return array_column(app(ClinicSchedule::class)->slots($this->doctor->id, Carbon::parse($date), $forAdmin), 'time');
    }

    private function book(array $attr = [])
    {
        $this->withSession(['reg_captcha' => 5, 'reg_form_at' => now()->timestamp - 60]);

        return $this->post('/daftar', $attr + [
            'name' => 'Siti Aminah', 'phone' => '081322221111', 'visit_date' => '2027-01-05', 'visit_time' => '10:00',
            'complaint' => 'gigi berlubang ngilu sekali', 'captcha' => 5, 'agree' => 1,
        ]);
    }

    public function test_default_schedule_matches_the_old_config(): void
    {
        $this->assertCount(24, $this->times('2027-01-05'));
        $this->assertSame([], $this->times('2027-01-10')); // Minggu
        $this->get('/')->assertSee('Senin – Sabtu, 09:00 – 21:00 WIB');
    }

    public function test_admin_changes_weekly_schedule_and_patients_see_it(): void
    {
        $days = [];
        foreach (range(0, 6) as $d) {
            $days[$d] = ['is_open' => $d === 2 ? 1 : null, 'open' => '13:00', 'close' => '17:00', 'break_start' => '15:00', 'break_end' => '15:30', 'capacity' => 1];
        }
        $this->actingAs($this->admin)->put('/admin/jadwal', ['doctor_id' => $this->doctor->id, 'days' => $days])->assertSessionHasNoErrors();

        $this->assertSame(['13:00', '13:30', '14:00', '14:30', '15:30', '16:00', '16:30'], $this->times('2027-01-05'));
        $this->getJson('/daftar/slot?date=2027-01-05')->assertJsonPath('slots.0.left', 1);
        $this->getJson('/daftar/slot?date=2027-01-06')->assertJson(['open' => false, 'slots' => []]);
        $this->get('/')->assertSee('Selasa, 13:00 – 17:00 WIB');

        $days[2]['close'] = '12:00';
        $this->put('/admin/jadwal', ['doctor_id' => $this->doctor->id, 'days' => $days])->assertSessionHasErrors('days.2');
    }

    public function test_override_beats_weekly_and_lists_affected_patients(): void
    {
        $r = $this->reg(['visit_date' => '2027-01-05']);
        $this->actingAs($this->admin)->post('/admin/jadwal/tanggal', ['doctor_id' => $this->doctor->id, 'date' => '2027-01-05', 'is_open' => 0, 'capacity' => 2, 'note' => 'cuti'])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->times('2027-01-05'));
        $this->assertModelExists($r);
        $this->get('/admin/jadwal')->assertOk()->assertSee('Perlu Dipindahkan')->assertSee('cuti');
        $this->book()->assertSessionHasErrors('visit_date');

        $this->delete('/admin/jadwal/tanggal/' . ScheduleOverride::first()->id);
        $this->assertCount(24, $this->times('2027-01-05'));
    }

    public function test_reduced_capacity_flags_only_the_excess_patient(): void
    {
        $this->reg(['visit_date' => '2027-01-05']);
        $second = $this->reg(['visit_date' => '2027-01-05']);
        DoctorSchedule::create(['doctor_id' => $this->doctor->id, 'day_of_week' => 2, 'is_open' => true, 'open' => '09:00', 'close' => '12:00', 'capacity' => 1]);
        $this->assertSame([$second->id], app(ClinicSchedule::class)->affected($this->doctor->id)->pluck('id')->all());
    }

    public function test_quota_applies_to_online_and_admin(): void
    {
        $this->reg(['visit_date' => '2027-01-05', 'visit_time' => '10:00']);
        $this->book()->assertRedirect('/daftar/berhasil');
        $this->book(['name' => 'Andi Wijaya', 'phone' => '081955554444'])->assertSessionHasErrors('visit_time');

        $form = ['name' => 'Rudi', 'phone' => '081200001111', 'doctor_id' => $this->doctor->id, 'visit_date' => '2027-01-05', 'visit_time' => '10:00', 'complaint' => 'karang gigi'];
        $this->actingAs($this->admin)->post('/admin/pendaftaran', $form)->assertSessionHasErrors('visit_time');
        $this->post('/admin/pendaftaran', ['visit_time' => '10:30'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('1030-1', Registration::latest('id')->first()->queue_number);
        $this->post('/admin/pendaftaran', ['visit_date' => '2027-01-10'] + $form)->assertSessionHasErrors('visit_time');
    }

    public function test_queue_number_follows_time_not_approval_order(): void
    {
        $late = $this->reg(['visit_time' => '15:00']);
        $a = $this->reg();
        $b = $this->reg();
        $this->actingAs($this->admin);
        foreach ([$late, $b, $a, $b] as $r) { // ACC dobel tidak mengubah nomor
            $this->post("/admin/pendaftaran/{$r->id}/konfirmasi")->assertSessionHas('wa_url');
        }
        $this->assertSame(['1500-1', '0930-2', '0930-1'], [$late->fresh()->queue_number, $a->fresh()->queue_number, $b->fresh()->queue_number]);
        $this->assertStringContainsString('0930-1', rawurldecode(session('wa_url')));
    }

    public function test_full_queue_flow(): void
    {
        $first = $this->reg(['visit_time' => '09:00']);
        $second = $this->reg(['visit_time' => '09:30']);
        $this->actingAs($this->admin);
        $this->post("/admin/pendaftaran/{$second->id}/status", ['status' => 'hadir'])->assertSessionHas('error'); // belum ACC
        foreach ([$first, $second] as $r) {
            $this->post("/admin/pendaftaran/{$r->id}/konfirmasi");
        }
        $this->post("/admin/pendaftaran/{$second->id}/status", ['status' => 'hadir'])->assertSessionHas('success');
        $this->get('/admin/pendaftaran')->assertOk()->assertSee('0930-1');
        $this->get('/admin')->assertOk();

        // pasien 09:00 belum datang → tidak menahan antrean
        $this->actingAs($this->doctor)->get('/dokter')->assertOk()->assertViewHas('next', fn ($n) => $n->id === $second->id);
        $this->post("/dokter/panggil/{$first->id}")->assertSessionHas('error');
        $this->post("/dokter/periksa/{$first->id}", ['final_action' => 'Scaling'])->assertSessionHas('error');
        $this->assertDatabaseCount('medical_records', 0);

        $this->post("/dokter/panggil/{$second->id}")->assertRedirect("/dokter/periksa/{$second->id}");
        $this->get("/dokter/periksa/{$second->id}")->assertOk();
        $this->get('/cek-antrean?kode=' . $second->booking_code)->assertSee('Giliran Anda')->assertDontSee('Santoso');
        $this->post("/dokter/periksa/{$second->id}", ['final_action' => 'Scaling'])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $second->fresh()->status);

        $this->actingAs($this->admin)->post("/admin/pendaftaran/{$first->id}/status", ['status' => 'tidak_hadir']);
        $this->assertSame('Tidak Hadir', $first->fresh()->status_label);
        foreach (['/admin/laporan', '/admin/laporan/cetak', '/rekam-medis', "/riwayat-pasien/{$first->patient_id}", "/riwayat-pasien/{$first->patient_id}/cetak"] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_reschedule_issues_a_new_number_and_respects_quota(): void
    {
        $r = $this->reg();
        $this->actingAs($this->admin)->post("/admin/pendaftaran/{$r->id}/konfirmasi");
        $this->get("/admin/pendaftaran/{$r->id}/jadwal")->assertOk();
        $to = ['doctor_id' => $this->doctor->id, 'visit_date' => '2027-01-06', 'visit_time' => '11:00'];
        $this->put("/admin/pendaftaran/{$r->id}/jadwal", ['visit_date' => '2027-01-10'] + $to)->assertSessionHasErrors('visit_time');
        $this->put("/admin/pendaftaran/{$r->id}/jadwal", $to)->assertSessionHasNoErrors();
        $this->assertSame('1100-1', $r->fresh()->queue_number);
    }

    public function test_second_doctor_gets_own_schedule_and_queue(): void
    {
        $this->get('/daftar')->assertOk()->assertDontSee('name="doctor_id"', false);
        $two = User::factory()->create(['name' => 'drg. Dua', 'username' => 'dua', 'role' => 'dokter']);
        $this->get('/daftar')->assertSee('drg. Dua');
        $this->reg(['visit_date' => '2027-01-05', 'visit_time' => '10:00']);
        $this->reg(['visit_date' => '2027-01-05', 'visit_time' => '10:00']);

        $this->book()->assertSessionHasErrors('visit_time');
        $this->book(['doctor_id' => $two->id])->assertRedirect('/daftar/berhasil');
        $mine = Registration::where('doctor_id', $two->id)->first();
        $mine->approve($this->admin->id);
        $this->actingAs($two)->get('/dokter?date=2027-01-05')->assertViewHas('queue', fn ($q) => $q->pluck('id')->all() === [$mine->id]);
        $this->actingAs($this->admin)->get('/admin/jadwal?doctor_id=' . $two->id)->assertOk()->assertSee('drg. Dua');
    }

    public function test_only_admin_can_edit_the_schedule(): void
    {
        $this->get('/admin/jadwal')->assertRedirect('/login');
        $this->assertNotSame(200, $this->actingAs($this->doctor)->get('/admin/jadwal')->status());
        $this->get('/cek-antrean?kode=SALAH')->assertOk()->assertSee('tidak ditemukan');
    }
}
