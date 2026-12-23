<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionRelaxation extends Model
{
    protected $fillable = [
        'center_id',
        'inspection_parameter_id',
        'parameter_code',
        'original_standard',
        'relaxed_standard',
        'approval_document',
        'approving_authority',
        'approval_date',
        'approval_reason',
    ];

    protected function casts(): array
    {
        return [
            'original_standard' => 'decimal:2',
            'relaxed_standard' => 'decimal:2',
            'approval_date' => 'date',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
