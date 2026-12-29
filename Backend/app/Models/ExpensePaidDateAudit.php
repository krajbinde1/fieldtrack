<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpensePaidDateAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'expense_claim_id',
        'previous_paid_date',
        'actual_paid_date',
        'reason',
        'updated_by',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_paid_date' => 'date',
            'actual_paid_date' => 'date',
            'updated_at' => 'datetime',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
