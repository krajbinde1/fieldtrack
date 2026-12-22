<?php

namespace App\Models;

use App\Enums\CenterIncomeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CenterIncome extends Model
{
    protected $fillable = [
        'center_id',
        'amount',
        'income_date',
        'category',
        'reference',
        'description',
        'status',
        'documents',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'income_date' => 'date',
            'status' => CenterIncomeStatus::class,
            'documents' => 'array',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}