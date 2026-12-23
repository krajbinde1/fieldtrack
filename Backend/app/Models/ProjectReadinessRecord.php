<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectReadinessRecord extends Model
{
    protected $fillable = [
        'scheme_id',
        'parameter_code',
        'status',
        'values',
        'remarks',
        'evidence_path',
        'verified_by_user_id',
        'verified_at',
        'master_version',
    ];

    protected function casts(): array
    {
        return [
            'values' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class);
    }
}
