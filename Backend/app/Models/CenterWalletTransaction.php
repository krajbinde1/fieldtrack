<?php

namespace App\Models;

use App\Enums\WalletEntryType;
use App\Enums\WalletTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class CenterWalletTransaction extends Model
{
    protected $fillable = [
        'wallet_id',
        'center_id',
        'transaction_number',
        'transaction_date',
        'transaction_type',
        'entry_type',
        'amount',
        'balance_before',
        'balance_after',
        'particulars',
        'external_reference',
        'expense_id',
        'fund_transfer_id',
        'fund_return_id',
        'reversal_of_transaction_id',
        'remarks',
        'created_by',
        'approved_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'transaction_type' => WalletTransactionType::class,
            'entry_type' => WalletEntryType::class,
            'amount' => 'decimal:2',
            'balance_before' => 'decimal:2',
            'balance_after' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (CenterWalletTransaction $transaction): void {
            $locked = [
                'amount',
                'entry_type',
                'transaction_type',
                'balance_before',
                'balance_after',
                'transaction_date',
                'expense_id',
                'fund_transfer_id',
                'fund_return_id',
                'reversal_of_transaction_id',
            ];

            if ($transaction->isDirty($locked)) {
                throw new RuntimeException('Posted wallet transactions cannot be changed.');
            }
        });

        static::deleting(function (): void {
            throw new RuntimeException('Posted wallet transactions cannot be deleted.');
        });
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CenterWallet::class, 'wallet_id');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_id');
    }

    public function fundTransfer(): BelongsTo
    {
        return $this->belongsTo(CenterWalletFundTransfer::class, 'fund_transfer_id');
    }

    public function fundReturn(): BelongsTo
    {
        return $this->belongsTo(CenterWalletFundReturn::class, 'fund_return_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_transaction_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
