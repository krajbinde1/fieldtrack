<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BudgetWithdrawalRequest extends Model
{
    protected $fillable = [
        'center_id',
        'reference',
        'status',
        'requested_amount',
        'approved_amount',
        'reason',
        'director_remarks',
        'requested_by',
        'approved_by',
        'approved_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'approved_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(CenterBudgetWithdrawal::class);
    }
}
