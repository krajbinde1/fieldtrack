<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobileAccountAudit extends Model
{
    protected $fillable = [
        'action',
        'actor_user_id',
        'director_user_id',
        'finance_user_id',
        'subject_user_id',
        'context',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function director(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_user_id');
    }

    public function finance(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finance_user_id');
    }
}
