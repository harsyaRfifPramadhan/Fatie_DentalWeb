<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jadwal rutin mingguan per dokter. Hari tanpa baris memakai nilai bawaan config/clinic.php.
        Schema::create('doctor_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0 = Minggu ... 6 = Sabtu
            $table->boolean('is_open')->default(true);
            $this->hours($table);
            $table->timestamps();
            $table->unique(['doctor_id', 'day_of_week']);
        });

        // Perubahan pada tanggal tertentu (cuti / jam khusus), mengalahkan jadwal mingguan
        Schema::create('schedule_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_id')->constrained('users')->cascadeOnDelete();
            $table->date('date');
            $table->boolean('is_open')->default(false);
            $this->hours($table);
            $table->string('note', 150)->nullable();
            $table->timestamps();
            $table->unique(['doctor_id', 'date']);
        });

        Schema::table('registrations', function (Blueprint $table) {
            $table->foreignId('doctor_id')->nullable()->after('patient_id')->constrained('users')->nullOnDelete();
            $table->string('queue_number', 10)->nullable()->after('visit_time'); // mis. 0930-1, terbit saat di-ACC
            $table->timestamp('checked_in_at')->nullable()->after('verified_by');
            $table->timestamp('called_at')->nullable()->after('checked_in_at');
            $table->unique(['doctor_id', 'visit_date', 'queue_number']);
        });

        // Data lama: pasangkan ke dokter pertama dan beri nomor antrean bagi yang sudah di-ACC
        $doctorId = DB::table('users')->where('role', 'dokter')->orderBy('id')->value('id');
        $seq = [];
        foreach (DB::table('registrations')->orderBy('id')->get(['id', 'visit_date', 'visit_time', 'verified_at']) as $r) {
            $number = null;
            if ($r->verified_at) {
                $slot = str_replace(':', '', substr($r->visit_time, 0, 5));
                $key = $r->visit_date . $slot;
                $seq[$key] = ($seq[$key] ?? 0) + 1;
                $number = $slot . '-' . $seq[$key];
            }
            DB::table('registrations')->where('id', $r->id)->update(['doctor_id' => $doctorId, 'queue_number' => $number]);
        }
    }

    private function hours(Blueprint $table): void
    {
        $table->string('open', 5)->nullable();
        $table->string('close', 5)->nullable();
        $table->string('break_start', 5)->nullable();
        $table->string('break_end', 5)->nullable();
        $table->unsignedTinyInteger('capacity')->default(2);
    }

    public function down(): void
    {
        Schema::table('registrations', function (Blueprint $table) {
            $table->dropForeign(['doctor_id']);
            $table->dropUnique(['doctor_id', 'visit_date', 'queue_number']);
            $table->dropColumn(['doctor_id', 'queue_number', 'checked_in_at', 'called_at']);
        });
        Schema::dropIfExists('schedule_overrides');
        Schema::dropIfExists('doctor_schedules');
    }
};
