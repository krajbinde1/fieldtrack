<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CenterDirectFundAuthorization extends Model
{
    protected $fillable = [
        'center_id',
        'reference',
        'status',
        'amount',
        'credited_amount',
        'reason',
        'remarks',
        'authorized_by',
        'authorized_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'authorized_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CenterFundCredit::class, 'direct_fund_authorization_id');
    }

    public function remainingAmount(): string
    {
        return \App\Support\Money::sub($this->amount, $this->credited_amount);
    }
}
