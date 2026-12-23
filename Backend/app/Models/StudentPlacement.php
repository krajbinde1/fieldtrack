<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentPlacement extends Model
{
    protected $fillable = [
        'admission_id', 'inspection_batch_id', 'company_name', 'job_designation', 'job_location',
        'joining_on', 'monthly_salary', 'employment_type', 'offer_letter_path', 'joining_proof_path',
        'salary_proof_path', 'verification_status', 'status',
    ];

    protected function casts(): array
    {
        return ['joining_on' => 'date'];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function retentionRecords(): HasMany { return $this->hasMany(StudentRetentionRecord::class); }
}
