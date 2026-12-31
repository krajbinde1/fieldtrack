<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterInterestSettlement extends Model
{
    protected $fillable = [
        'center_id',
        'reference',
        'amount',
        'settled_on',
        'utr',
        'remarks',
        'recorded_by',
        'center_budget_withdrawal_id',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'settled_on' => 'date',
            'reversed_at' => 'datetime',
        ];
    }
}
