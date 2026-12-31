<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterPrincipalRepayment extends Model
{
    protected $fillable = [
        'center_id',
        'center_budget_withdrawal_id',
        'center_fund_credit_id',
        'amount',
        'repaid_on',
        'opening_principal',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'repaid_on' => 'date',
            'opening_principal' => 'boolean',
            'reversed_at' => 'datetime',
        ];
    }
}
