<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncomeAdjustmentReversal extends Model
{
    protected $fillable = [
        'income_adjustment_line_id',
        'amount',
        'effective_date',
        'reason',
        'status',
        'requested_by',
        'requested_at',
        'authorized_by',
        'authorized_at',
        'executed_by',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'effective_date' => 'date',
            'requested_at' => 'datetime',
            'authorized_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(IncomeAdjustmentLine::class, 'income_adjustment_line_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function executedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
