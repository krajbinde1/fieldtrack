<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionCorrectionAudit extends Model
{
    protected $fillable = [
        'inspection_id',
        'inspection_answer_id',
        'original_status',
        'original_values',
        'corrected_status',
        'corrected_values',
        'correction_reason',
        'corrected_by_user_id',
        'corrected_by_designation',
        'corrected_at',
    ];

    protected function casts(): array
    {
        return [
            'original_values' => 'array',
            'corrected_values' => 'array',
            'corrected_at' => 'datetime',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(InspectionAnswer::class, 'inspection_answer_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }
}
