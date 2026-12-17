<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceCorrectionRequest extends Model
{
    protected $fillable = [
        'employee_id', 'center_id', 'attendance_date', 'original_status', 'original_punch_in',
        'original_punch_out', 'requested_status', 'requested_punch_in', 'requested_punch_out',
        'reason', 'evidence_path', 'status', 'requested_by', 'decided_by', 'decided_at', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
