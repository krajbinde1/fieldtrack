<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FundRaiseDirectorApproval extends Model
{
    protected $fillable = [
        'fund_raise_request_id',
        'director_user_id',
        'action',
        'approved_amount',
        'remarks',
        'acted_at',
    ];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
            'approved_amount' => 'decimal:2',
        ];
    }
}
