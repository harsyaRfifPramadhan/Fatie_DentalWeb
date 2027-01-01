<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPasswordTest extends TestCase
{
    use RefreshDatabase;

    private array $form = ['current_password' => 'admin123', 'password' => 'passwordbaru1', 'password_confirmation' => 'passwordbaru1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_admin_changes_password_and_other_devices_are_signed_out(): void
    {
        $admin = User::where('role', 'admin')->first();
        $doctor = User::where('role', 'dokter')->first();
        foreach (['lain' => $admin->id, 'dokter' => $doctor->id] as $id => $user) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $user, 'payload' => '', 'last_activity' => time()]);
        }
        $this->actingAs($admin)->get('/admin/ganti-password')->assertOk();
        $this->put('/admin/ganti-password', $this->form)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['dokter'], DB::table('sessions')->pluck('id')->all());
        $this->get('/admin')->assertOk(); // tetap login

        auth()->logout();
        $this->post('/login', ['username' => 'admin', 'password' => 'admin123', 'role' => 'admin'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'admin', 'password' => 'passwordbaru1', 'role' => 'admin'])->assertRedirect('/admin');
    }

    public function test_invalid_changes_are_rejected(): void
    {
        $this->actingAs(User::where('role', 'admin')->first());
        $this->put('/admin/ganti-password', ['current_password' => 'salah'] + $this->form)->assertSessionHasErrors('current_password');
        $this->put('/admin/ganti-password', ['password_confirmation' => 'beda'] + $this->form)->assertSessionHasErrors('password');
        $this->put('/admin/ganti-password', ['password' => 'admin123', 'password_confirmation' => 'admin123'] + $this->form)->assertSessionHasErrors('password');
        $this->actingAs(User::where('role', 'dokter')->first())->get('/admin/ganti-password')->assertForbidden();
    }
}
