<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeSalaryStructure extends Model
{
    protected $fillable = [
        'employee_id', 'center_id', 'structure_method', 'monthly_gross', 'net_monthly', 'components',
        'fixed_deductions', 'statutory_lines', 'effective_from', 'revision_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'monthly_gross' => 'decimal:2',
            'net_monthly' => 'decimal:2',
            'components' => 'array',
            'fixed_deductions' => 'array',
            'statutory_lines' => 'array',
            'effective_from' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
