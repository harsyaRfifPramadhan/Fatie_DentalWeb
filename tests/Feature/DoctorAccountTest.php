<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\Registration;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $form = ['name' => 'drg. Sari', 'username' => 'Sari', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('role', 'admin')->first();
    }

    private function addDoctor(): User
    {
        $this->actingAs($this->admin)->post('/admin/akun-dokter', $this->form)->assertSessionHasNoErrors();

        return User::where('username', 'sari')->firstOrFail();
    }

    private function login(string $password)
    {
        auth()->logout();

        return $this->post('/login', ['username' => 'sari', 'password' => $password, 'role' => 'dokter']);
    }

    public function test_admin_adds_doctor_who_can_log_in_and_be_chosen(): void
    {
        $doctor = $this->addDoctor();
        $this->assertSame('dokter', $doctor->role);
        $this->get('/admin/akun-dokter')->assertOk()->assertSee('drg. Sari');
        $this->get('/admin/jadwal?doctor_id=' . $doctor->id)->assertOk();
        $this->get('/daftar')->assertSee('drg. Sari');
        $this->login('rahasia123')->assertRedirect('/dokter');
        $this->get('/dokter')->assertOk();
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $this->post('/admin/akun-dokter', ['username' => 'dokter'] + $this->form)->assertSessionHasErrors('username');
        $this->post('/admin/akun-dokter', ['username' => 'a b'] + $this->form)->assertSessionHasErrors('username');
        $this->post('/admin/akun-dokter', ['password_confirmation' => 'beda'] + $this->form)->assertSessionHasErrors('password');
        $this->assertSame(2, User::count());
    }

    public function test_edit_keeps_password_when_blank_and_changes_it_when_filled(): void
    {
        $doctor = $this->addDoctor();
        $this->get("/admin/akun-dokter/{$doctor->id}/edit")->assertOk();
        $this->put("/admin/akun-dokter/{$doctor->id}", ['name' => 'drg. Sari Dewi', 'username' => 'sari', 'password' => ''])->assertSessionHasNoErrors();
        $this->login('rahasia123')->assertRedirect('/dokter');
        $this->actingAs($this->admin)->put("/admin/akun-dokter/{$doctor->id}", ['password' => 'barubaru1', 'password_confirmation' => 'barubaru1'] + $this->form);
        $this->login('rahasia123')->assertSessionHasErrors('username');
        $this->login('barubaru1')->assertRedirect('/dokter');
    }

    public function test_deactivation_rules(): void
    {
        $first = User::where('username', 'dokter')->first();
        $this->actingAs($this->admin)->post("/admin/akun-dokter/{$first->id}/status")->assertSessionHas('error'); // dokter terakhir
        $doctor = $this->addDoctor();
        $reg = Registration::create([
            'patient_id' => Patient::create(['name' => 'Budi', 'phone' => '081234567890'])->id, 'doctor_id' => $doctor->id,
            'visit_date' => now()->addDay()->toDateString(), 'visit_time' => '10:00', 'complaint' => 'ngilu', 'status' => 'menunggu',
        ]);
        $this->post("/admin/akun-dokter/{$doctor->id}/status")->assertSessionHas('error');
        $this->assertTrue($doctor->fresh()->is_active);

        $reg->delete();
        $this->post("/admin/akun-dokter/{$doctor->id}/status")->assertSessionHas('success');
        $this->get('/daftar')->assertDontSee('drg. Sari');
        $this->actingAs($doctor->fresh())->get('/dokter')->assertForbidden();
        $this->login('rahasia123')->assertSessionHasErrors('username');

        $this->actingAs($this->admin)->post("/admin/akun-dokter/{$doctor->id}/status");
        $this->login('rahasia123')->assertRedirect('/dokter');
    }

    public function test_only_admin_and_only_doctor_accounts(): void
    {
        $doctor = User::where('username', 'dokter')->first();
        $this->actingAs($doctor)->get('/admin/akun-dokter')->assertForbidden();
        $this->post('/admin/akun-dokter', $this->form)->assertForbidden();
        $this->actingAs($this->admin)->get("/admin/akun-dokter/{$this->admin->id}/edit")->assertNotFound();
    }
}
