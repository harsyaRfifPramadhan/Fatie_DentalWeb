<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\PasswordController;
use App\Http\Controllers\Admin\PatientController;
use App\Http\Controllers\Admin\RegistrationController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\TrainingDataController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Dokter\ExaminationController;
use App\Http\Controllers\Dokter\QueueController;
use App\Http\Controllers\MedicalRecordController;
use App\Http\Controllers\OnlineRegistrationController;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Support\Facades\Route;

// ---------- Publik ----------
Route::view('/', 'landing')->name('landing');

// Pendaftaran online pasien (dibatasi: 6 kirim / 10 menit / IP; cek slot 60 / menit / IP)
Route::get('/daftar', [OnlineRegistrationController::class, 'create'])->name('register.create');
Route::post('/daftar', [OnlineRegistrationController::class, 'store'])->middleware('throttle:6,10')->name('register.store');
Route::get('/daftar/slot', [OnlineRegistrationController::class, 'slots'])->middleware('throttle:60,1')->name('register.slots');
Route::get('/daftar/berhasil', [OnlineRegistrationController::class, 'success'])->name('register.success');

Route::get('/cek-antrean', [OnlineRegistrationController::class, 'check'])->middleware('throttle:20,1')->name('queue.check');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---------- Admin klinik ----------
Route::middleware(['auth', RoleMiddleware::class . ':admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/pendaftaran', [RegistrationController::class, 'index'])->name('registrations.index');
        Route::get('/pendaftaran/baru', [RegistrationController::class, 'create'])->name('registrations.create');
        Route::post('/pendaftaran', [RegistrationController::class, 'store'])->name('registrations.store');
        Route::post('/pendaftaran/{registration}/konfirmasi', [RegistrationController::class, 'confirm'])->name('registrations.confirm');
        Route::post('/pendaftaran/{registration}/status', [RegistrationController::class, 'status'])->name('registrations.status');
        Route::get('/pendaftaran/{registration}/jadwal', [RegistrationController::class, 'editSchedule'])->name('registrations.reschedule');
        Route::put('/pendaftaran/{registration}/jadwal', [RegistrationController::class, 'updateSchedule'])->name('registrations.reschedule.update');
        Route::delete('/pendaftaran/{registration}', [RegistrationController::class, 'destroy'])->name('registrations.destroy');

        Route::get('/jadwal', [ScheduleController::class, 'index'])->name('schedule.index');
        Route::put('/jadwal', [ScheduleController::class, 'updateWeekly'])->name('schedule.weekly');
        Route::get('/jadwal/slot', [ScheduleController::class, 'slots'])->name('schedule.slots');
        Route::post('/jadwal/tanggal', [ScheduleController::class, 'storeOverride'])->name('schedule.overrides.store');
        Route::delete('/jadwal/tanggal/{override}', [ScheduleController::class, 'destroyOverride'])->name('schedule.overrides.destroy');

        Route::get('/akun-dokter', [DoctorController::class, 'index'])->name('doctors.index');
        Route::get('/akun-dokter/baru', [DoctorController::class, 'create'])->name('doctors.create');
        Route::post('/akun-dokter', [DoctorController::class, 'store'])->name('doctors.store');
        Route::get('/akun-dokter/{doctor}/edit', [DoctorController::class, 'edit'])->name('doctors.edit');
        Route::put('/akun-dokter/{doctor}', [DoctorController::class, 'update'])->name('doctors.update');
        Route::post('/akun-dokter/{doctor}/status', [DoctorController::class, 'toggle'])->name('doctors.toggle');

        Route::get('/ganti-password', [PasswordController::class, 'edit'])->name('password.edit');
        Route::put('/ganti-password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.update');

        Route::get('/pasien', [PatientController::class, 'index'])->name('patients.index');
        Route::get('/pasien/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
        Route::put('/pasien/{patient}', [PatientController::class, 'update'])->name('patients.update');
        Route::delete('/pasien/{patient}', [PatientController::class, 'destroy'])->name('patients.destroy');

        Route::get('/data-training', [TrainingDataController::class, 'index'])->name('training.index');
        Route::post('/data-training', [TrainingDataController::class, 'store'])->name('training.store');
        Route::delete('/data-training/{training}', [TrainingDataController::class, 'destroy'])->name('training.destroy');

        Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/laporan/cetak', [ReportController::class, 'print'])->name('reports.print');
        Route::get('/laporan/ekspor', [ReportController::class, 'export'])->name('reports.export');
    });

// ---------- Dokter gigi ----------
Route::middleware(['auth', RoleMiddleware::class . ':dokter'])
    ->prefix('dokter')
    ->name('dokter.')
    ->group(function () {
        Route::get('/', [QueueController::class, 'index'])->name('index');
        Route::post('/panggil/{registration}', [QueueController::class, 'call'])->name('call');
        Route::get('/periksa/{registration}', [ExaminationController::class, 'show'])->name('examine');
        Route::post('/periksa/{registration}', [ExaminationController::class, 'store'])->name('examine.store');
    });

// ---------- Rekam medis & riwayat pasien (Admin dan Dokter) ----------
Route::middleware(['auth', RoleMiddleware::class . ':admin,dokter'])->group(function () {
    Route::get('/rekam-medis', [MedicalRecordController::class, 'index'])->name('records.index');
    Route::get('/riwayat-pasien', [MedicalRecordController::class, 'patients'])->name('records.patients');
    Route::get('/riwayat-pasien/{patient}', [MedicalRecordController::class, 'history'])->name('records.history');
    Route::get('/riwayat-pasien/{patient}/cetak', [MedicalRecordController::class, 'printHistory'])->name('records.print');
});
