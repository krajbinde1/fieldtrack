<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountDeletionRequest extends Model
{
    public const STATUS_IDENTITY_UNVERIFIED = 'identity_unverified';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_DEACTIVATED = 'deactivated';

    protected $fillable = [
        'user_id',
        'login_id',
        'submitted_contact',
        'channel',
        'statement',
        'status',
        'identity_verified_at',
        'decision_reason',
        'decided_by',
        'decided_at',
        'deactivated_at',
    ];

    protected function casts(): array
    {
        return [
            'identity_verified_at' => 'datetime',
            'decided_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AccountDeletionRequestEvent::class)->oldest();
    }
}
