<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CenterBudgetSetting extends Model
{
    protected $fillable = [
        'cutover_date',
        'expense_interest_disabled_at',
        'budget_enforcement_enabled',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'cutover_date' => 'date',
            'expense_interest_disabled_at' => 'datetime',
            'budget_enforcement_enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'cutover_date' => now('Asia/Kolkata')->toDateString(),
            'expense_interest_disabled_at' => now(),
            'budget_enforcement_enabled' => false,
        ]);
    }
}
