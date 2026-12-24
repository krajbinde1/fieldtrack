<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetExpenseLink extends Model
{
    protected $fillable = ['asset_id', 'expense_claim_id', 'expense_item_id', 'quantity', 'allocated_amount'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ExpenseItem::class, 'expense_item_id');
    }
}
