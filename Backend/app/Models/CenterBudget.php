<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CenterBudget extends Model
{
    protected $fillable = [
        'center_id',
        'opening_available_budget',
        'opening_principal',
        'opening_accrued_interest',
        'opening_as_of',
        'opening_status',
        'opening_verified_at',
        'opening_verified_by',
        'activated_at',
        'activated_by',
        'activation_note',
    ];

    protected function casts(): array
    {
        return [
            'opening_available_budget' => 'decimal:2',
            'opening_principal' => 'decimal:2',
            'opening_accrued_interest' => 'decimal:2',
            'opening_as_of' => 'date',
            'opening_verified_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CenterFundCredit::class, 'center_id', 'center_id');
    }

    public function isActive(): bool
    {
        return $this->activated_at !== null && $this->opening_status === 'verified';
    }
}
