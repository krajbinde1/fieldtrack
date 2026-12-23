<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentAssessment extends Model
{
    protected $fillable = [
        'admission_id', 'inspection_batch_id', 'assessment_type', 'assessment_agency', 'scheduled_on',
        'actual_on', 'marks', 'result', 'status', 'document_path', 'attempt_number', 'previous_assessment_id',
    ];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'actual_on' => 'date'];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function certifications(): HasMany { return $this->hasMany(StudentCertification::class); }
}
