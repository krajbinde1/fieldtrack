<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CenterBudgetWithdrawal extends Model
{
    protected $fillable = [
        'center_id',
        'budget_withdrawal_request_id',
        'center_fund_credit_id',
        'opening_principal',
        'reference',
        'amount',
        'principal_repaid',
        'interest_paid',
        'interest_settlement_id',
        'surplus_returned',
        'withdrawn_on',
        'payment_mode',
        'utr',
        'remarks',
        'idempotency_key',
        'executed_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'principal_repaid' => 'decimal:2',
            'interest_paid' => 'decimal:2',
            'surplus_returned' => 'decimal:2',
            'withdrawn_on' => 'date',
            'reversed_at' => 'datetime',
            'opening_principal' => 'boolean',
        ];
    }

    public function acknowledgements(): HasMany
    {
        return $this->hasMany(CenterBudgetWithdrawalAcknowledgement::class);
    }

    public function selectedCredit(): BelongsTo
    {
        return $this->belongsTo(CenterFundCredit::class, 'center_fund_credit_id');
    }

    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(CenterPrincipalRepayment::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(BudgetWithdrawalRequest::class, 'budget_withdrawal_request_id');
    }
}
