<?php

namespace App\Models;

use App\Enums\ExpenseClassification;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategoryCatalog extends Model
{
    protected $table = 'expense_category_catalog';

    protected $fillable = [
        'code',
        'label',
        'classification',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'classification' => ExpenseClassification::class,
        ];
    }
}