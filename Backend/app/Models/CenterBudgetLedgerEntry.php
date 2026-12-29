<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterBudgetLedgerEntry extends Model
{
    protected $fillable = [
        'center_id',
        'entry_date',
        'transaction_type',
        'reference',
        'description',
        'debit',
        'credit',
        'running_balance',
        'source_type',
        'source_id',
        'idempotency_key',
        'posted_by',
        'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'running_balance' => 'decimal:2',
            'reversed_at' => 'datetime',
        ];
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
