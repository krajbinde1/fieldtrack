<?php

namespace App\Models;

use App\Support\WalletLedger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class CenterWallet extends Model
{
    protected $fillable = [
        'center_id',
        'opening_balance',
        'balance',
        'low_balance_threshold',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'balance' => 'decimal:2',
            'low_balance_threshold' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (CenterWallet $wallet): void {
            if ($wallet->isDirty('balance') && ! WalletLedger::allowsBalanceChange()) {
                throw new RuntimeException('Wallet balance cannot be edited directly.');
            }

            if ($wallet->isDirty('opening_balance') && ! WalletLedger::allowsBalanceChange()) {
                throw new RuntimeException('Opening balance cannot be edited directly.');
            }
        });

        static::deleting(function (): void {
            throw new RuntimeException('A center wallet cannot be deleted while financial controls are active.');
        });
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CenterWalletTransaction::class, 'wallet_id');
    }
}
