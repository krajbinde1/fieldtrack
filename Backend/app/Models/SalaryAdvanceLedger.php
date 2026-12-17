<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryAdvanceLedger extends Model
{
    protected $fillable = [
        'employee_id', 'center_id', 'salary_advance_request_id', 'payroll_employee_line_id',
        'final_settlement_id', 'type', 'advance_paid', 'recovery_amount', 'payroll_month',
        'payment_reference', 'remarks', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'advance_paid' => 'decimal:2',
            'recovery_amount' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(SalaryAdvanceRequest::class, 'salary_advance_request_id');
    }
}
