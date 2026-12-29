<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterFundCredit extends Model
{
    protected $fillable = [
        'center_id',
        'fund_raise_request_id',
        'reference',
        'amount',
        'remaining_principal',
        'credited_on',
        'utr',
        'remarks',
        'idempotency_key',
        'credited_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'remaining_principal' => 'decimal:2',
            'credited_on' => 'date',
            'reversed_at' => 'datetime',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(FundRaiseRequest::class, 'fund_raise_request_id');
    }
}
