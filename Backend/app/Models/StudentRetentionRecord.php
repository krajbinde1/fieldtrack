<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentRetentionRecord extends Model
{
    protected $fillable = [
        'student_placement_id', 'admission_id', 'tracked_on', 'employment_status', 'confirmation_source',
        'verified_by_user_id', 'evidence_path', 'remarks', 'next_tracking_due_on',
    ];

    protected function casts(): array
    {
        return ['tracked_on' => 'date', 'next_tracking_due_on' => 'date'];
    }

    public function placement(): BelongsTo { return $this->belongsTo(StudentPlacement::class, 'student_placement_id'); }
    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
}
