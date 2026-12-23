<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryAdvanceRequest extends Model
{
    public const PENDING_MANAGER = 'pending_manager';

    public const PENDING_COORDINATOR = 'pending_coordinator';

    public const PENDING_DIRECTOR = 'pending_director';

    public const APPROVED = 'approved_pending_payment';

    public const PAID = 'advance_paid';

    public const RECOVERING = 'recovery_in_progress';

    public const RECOVERED = 'fully_recovered';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'employee_id', 'center_id', 'requested_amount', 'approved_amount', 'reason',
        'recovery_method', 'approved_recovery_method', 'recovery_start', 'approved_recovery_start',
        'installments', 'approved_installments', 'monthly_recovery', 'approved_monthly_recovery',
        'reserved_amount', 'status', 'requested_by', 'document_path', 'outstanding_at_request',
    ];

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'monthly_recovery' => 'decimal:2',
            'approved_monthly_recovery' => 'decimal:2',
            'reserved_amount' => 'decimal:2',
            'outstanding_at_request' => 'decimal:2',
            'recovery_start' => 'date',
            'approved_recovery_start' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }
}
