<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentAttendance extends Model
{
    protected $fillable = [
        'admission_id', 'inspection_batch_id', 'center_id', 'attendance_date', 'status',
        'source', 'recorded_by_user_id', 'remarks',
    ];

    protected function casts(): array
    {
        return ['attendance_date' => 'date'];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
    public function corrections(): HasMany { return $this->hasMany(StudentAttendanceCorrection::class); }
}
