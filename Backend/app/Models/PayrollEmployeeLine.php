<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollEmployeeLine extends Model
{
    protected $fillable = [
        'payroll_run_id', 'employee_id', 'employee_code', 'employee_name', 'designation', 'snapshot',
        'monthly_gross', 'earned_salary', 'attendance_deduction', 'additional_earnings', 'statutory_deduction',
        'employer_contribution', 'advance_recovery', 'other_deductions', 'net_payable', 'payment_status',
        'paid_amount', 'incentive', 'bonus', 'adjustment_reason', 'slip_number',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'monthly_gross' => 'decimal:2',
            'earned_salary' => 'decimal:2',
            'attendance_deduction' => 'decimal:2',
            'additional_earnings' => 'decimal:2',
            'statutory_deduction' => 'decimal:2',
            'employer_contribution' => 'decimal:2',
            'advance_recovery' => 'decimal:2',
            'other_deductions' => 'decimal:2',
            'net_payable' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'incentive' => 'decimal:2',
            'bonus' => 'decimal:2',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayrollPayment::class);
    }
}
