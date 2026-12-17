<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterPayrollSetting extends Model
{
    protected $fillable = [
        'center_id', 'structure_method', 'calculation_method', 'weekly_off_days', 'effective_from',
        'employer_name', 'employer_address', 'employer_contact', 'employer_registration', 'logo_path', 'statutory_lines', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'weekly_off_days' => 'array',
            'statutory_lines' => 'array',
            'effective_from' => 'date',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
