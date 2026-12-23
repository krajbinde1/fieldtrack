<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentOjtRecord extends Model
{
    protected $fillable = [
        'admission_id', 'inspection_batch_id', 'ojt_applicable', 'company_name', 'location', 'supervisor_name',
        'planned_start_on', 'actual_joining_on', 'planned_completion_on', 'actual_completion_on',
        'duration_hours', 'stipend_note', 'status', 'joining_evidence_path', 'completion_certificate_path', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'ojt_applicable' => 'boolean',
            'planned_start_on' => 'date',
            'actual_joining_on' => 'date',
            'planned_completion_on' => 'date',
            'actual_completion_on' => 'date',
        ];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
}
