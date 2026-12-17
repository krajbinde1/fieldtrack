<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollAuditLog extends Model
{
    protected $fillable = [
        'action', 'center_id', 'actor_id', 'actor_role', 'reason', 'subject_type',
        'subject_id', 'previous_value', 'new_value',
    ];

    protected function casts(): array
    {
        return [
            'previous_value' => 'array',
            'new_value' => 'array',
        ];
    }
}
