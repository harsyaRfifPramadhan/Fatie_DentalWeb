<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Perubahan jadwal dokter pada satu tanggal (cuti atau jam khusus) */
class ScheduleOverride extends Model
{
    protected $fillable = ['doctor_id', 'date', 'is_open', 'open', 'close', 'break_start', 'break_end', 'capacity', 'note'];

    protected $casts = ['is_open' => 'boolean', 'capacity' => 'integer'];
}
