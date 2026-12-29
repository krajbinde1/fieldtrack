<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterBudgetReservation extends Model
{
    protected $fillable = [
        'center_id',
        'expense_claim_id',
        'amount',
        'status',
        'reserved_at',
        'released_at',
        'utilized_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'reserved_at' => 'datetime',
            'released_at' => 'datetime',
            'utilized_at' => 'datetime',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }
}
