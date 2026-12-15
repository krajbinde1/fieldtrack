<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CenterWalletFundTransfer extends Model
{
    protected $fillable = [
        'center_id',
        'center_manager_id',
        'amount',
        'payment_date',
        'payment_mode',
        'payment_reference',
        'attachment_disk',
        'attachment_path',
        'attachment_name',
        'remarks',
        'status',
        'idempotency_key',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function centerManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'center_manager_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(CenterWalletTransaction::class, 'fund_transfer_id');
    }
}
