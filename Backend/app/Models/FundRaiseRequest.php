<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FundRaiseRequest extends Model
{
    protected $fillable = [
        'center_id',
        'reference',
        'status',
        'requested_amount',
        'recommended_amount',
        'approved_amount',
        'credited_amount',
        'reason',
        'coordinator_remarks',
        'director_remarks',
        'required_director_user_ids',
        'requested_by',
        'coordinator_user_id',
        'submitted_to_director_at',
        'approved_at',
        'credited_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'recommended_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'required_director_user_ids' => 'array',
            'submitted_to_director_at' => 'datetime',
            'approved_at' => 'datetime',
            'credited_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FundRaiseRequestEvent::class);
    }

    public function directorApprovals(): HasMany
    {
        return $this->hasMany(FundRaiseDirectorApproval::class);
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CenterFundCredit::class);
    }

    public function remainingApproved(): string
    {
        return \App\Support\Money::sub($this->approved_amount ?? '0.00', $this->credited_amount ?? '0.00');
    }
}
