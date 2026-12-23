<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionOfficialApproval extends Model
{
    protected $fillable = [
        'scheme_id',
        'center_id',
        'approval_type',
        'status',
        'reference_number',
        'approving_authority',
        'approval_date',
        'document_path',
        'remarks',
        'recorded_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'approval_date' => 'date',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
