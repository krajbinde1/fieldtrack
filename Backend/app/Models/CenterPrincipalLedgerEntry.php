<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterPrincipalLedgerEntry extends Model
{
    protected $fillable = [
        'center_id',
        'entry_date',
        'transaction_type',
        'reference',
        'credit_amount',
        'repayment_amount',
        'outstanding_principal',
        'monthly_rate',
        'interest_days',
        'accrued_interest',
        'source_type',
        'source_id',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'credit_amount' => 'decimal:2',
            'repayment_amount' => 'decimal:2',
            'outstanding_principal' => 'decimal:2',
            'accrued_interest' => 'decimal:2',
        ];
    }
}
