<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpensePayment extends Model
{
    protected $fillable = [
        'expense_claim_id',
        'center_id',
        'amount',
        'payment_mode',
        'reference_number',
        'paid_on',
        'paid_at',
        'remarks',
        'paid_by_user_id',
        'paid_by_name',
        'attachment_disk',
        'attachment_path',
        'attachment_name',
        'payment_reference',
    ];

    protected static function booted(): void
    {
        static::created(function (ExpensePayment $payment): void {
            \App\Support\ExpensePaymentReference::assignToPayment($payment);
        });
        static::updating(function (ExpensePayment $payment): void {
            if ($payment->isDirty('payment_reference') && filled($payment->getOriginal('payment_reference'))) {
                $payment->payment_reference = $payment->getOriginal('payment_reference');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_on' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_user_id');
    }
}
