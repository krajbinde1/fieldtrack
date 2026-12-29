<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FundRaiseRequestEvent extends Model
{
    protected $fillable = [
        'fund_raise_request_id',
        'action',
        'requested_amount',
        'recommended_amount',
        'approved_amount',
        'credited_amount',
        'remarks',
        'acted_by',
        'acted_at',
    ];

    protected function casts(): array
    {
        return [
            'acted_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acted_by');
    }
}
