<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role'); // akun nonaktif tidak bisa login
            $table->string('email')->nullable()->change();              // login memakai username
        });
    }

    public function down(): void
    {
        // email dibiarkan nullable: akun dokter tanpa email akan membuat rollback gagal
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }
};
