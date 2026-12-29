<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterBudgetReversal extends Model
{
    protected $fillable = [
        'center_id',
        'reference',
        'source_type',
        'source_id',
        'status',
        'reason',
        'requested_by',
        'authorized_by',
        'executed_by',
        'authorized_at',
        'executed_at',
    ];

    protected function casts(): array
    {
        return [
            'authorized_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }
}
