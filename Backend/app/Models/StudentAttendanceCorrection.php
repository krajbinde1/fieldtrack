<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentAttendanceCorrection extends Model
{
    protected $fillable = ['student_attendance_id', 'from_status', 'to_status', 'corrected_by_user_id', 'reason'];
}
