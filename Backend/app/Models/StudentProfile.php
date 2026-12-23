<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentProfile extends Model
{
    protected $fillable = [
        'admission_id', 'student_status', 'hostel_name', 'room_number', 'bed_reference',
        'hostel_admitted_on', 'hostel_left_on', 'accommodation_status',
    ];

    protected function casts(): array
    {
        return ['hostel_admitted_on' => 'date', 'hostel_left_on' => 'date'];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }
}
