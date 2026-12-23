<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentCertification extends Model
{
    protected $fillable = [
        'admission_id', 'student_assessment_id', 'certification_agency', 'certificate_number',
        'issued_on', 'certificate_path', 'verification_status', 'distributed_on',
    ];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'distributed_on' => 'date'];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
}
