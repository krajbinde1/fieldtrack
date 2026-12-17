<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollPayment extends Model
{
    protected $fillable = [
        'batch_id', 'payroll_employee_line_id', 'salary_advance_request_id', 'final_settlement_id',
        'center_id', 'kind', 'amount', 'payment_date', 'payment_mode', 'reference_number',
        'proof_path', 'remarks', 'idempotency_key', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
        ];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployeeLine::class, 'payroll_employee_line_id');
    }
}
