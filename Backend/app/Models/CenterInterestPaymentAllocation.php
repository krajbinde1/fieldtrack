<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterInterestPaymentAllocation extends Model
{
    protected $fillable = [
        'center_id',
        'center_interest_settlement_id',
        'center_budget_withdrawal_id',
        'center_fund_credit_id',
        'opening_principal',
        'amount',
        'allocated_on',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'allocated_on' => 'date',
            'opening_principal' => 'boolean',
        ];
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(CenterInterestSettlement::class, 'center_interest_settlement_id');
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(CenterFundCredit::class, 'center_fund_credit_id');
    }
}
