<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDevicePolicyAudit extends Model
{
    protected $fillable = [
        'user_id',
        'previous_enabled',
        'new_enabled',
        'changed_by',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_enabled' => 'boolean',
            'new_enabled' => 'boolean',
            'changed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
