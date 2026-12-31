<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterBudgetWithdrawalAcknowledgement extends Model
{
    protected $fillable = [
        'center_id',
        'center_budget_withdrawal_id',
        'responder_user_id',
        'responder_name',
        'responder_role',
        'response',
        'reason',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'responded_at' => 'datetime',
        ];
    }

    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(CenterBudgetWithdrawal::class, 'center_budget_withdrawal_id');
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_user_id');
    }
}
