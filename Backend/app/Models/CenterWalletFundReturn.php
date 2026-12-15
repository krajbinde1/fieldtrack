<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CenterWalletFundReturn extends Model
{
    protected $fillable = [
        'center_id',
        'requested_by',
        'amount',
        'return_date',
        'payment_mode',
        'payment_reference',
        'attachment_disk',
        'attachment_path',
        'attachment_name',
        'remarks',
        'status',
        'confirmed_by',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'return_date' => 'date',
            'confirmed_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function transaction(): HasOne
    {
        return $this->hasOne(CenterWalletTransaction::class, 'fund_return_id');
    }
}
