<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jadwal rutin mingguan seorang dokter (satu baris per hari) */
class DoctorSchedule extends Model
{
    protected $fillable = ['doctor_id', 'day_of_week', 'is_open', 'open', 'close', 'break_start', 'break_end', 'capacity'];

    protected $casts = ['is_open' => 'boolean', 'day_of_week' => 'integer', 'capacity' => 'integer'];
}
