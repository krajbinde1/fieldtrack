<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterWalletReversal extends Model
{
    protected $fillable = [
        'center_id',
        'transaction_id',
        'kind',
        'entry_type',
        'amount',
        'transaction_date',
        'reason',
        'status',
        'requested_by',
        'authorized_by',
        'authorized_at',
        'executed_by',
        'executed_at',
        'reversal_transaction_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'transaction_date' => 'date',
            'authorized_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(CenterWalletTransaction::class, 'transaction_id');
    }

    public function reversalTransaction(): BelongsTo
    {
        return $this->belongsTo(CenterWalletTransaction::class, 'reversal_transaction_id');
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
