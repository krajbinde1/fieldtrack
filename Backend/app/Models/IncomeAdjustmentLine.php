<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncomeAdjustmentLine extends Model
{
    protected $fillable = [
        'income_adjustment_id',
        'center_income_id',
        'expense_claim_id',
        'amount',
        'effective_date',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_date' => 'date',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(IncomeAdjustment::class, 'income_adjustment_id');
    }

    public function income(): BelongsTo
    {
        return $this->belongsTo(CenterIncome::class, 'center_income_id');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(IncomeAdjustmentReversal::class);
    }
}
