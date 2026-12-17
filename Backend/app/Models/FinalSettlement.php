<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinalSettlement extends Model
{
    public const PENDING_COORDINATOR = 'pending_coordinator';

    public const PENDING_DIRECTOR = 'pending_director';

    public const APPROVED = 'approved_pending_payment';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'employee_id', 'center_id', 'resignation_date', 'last_working_date', 'exit_reason',
        'pending_salary', 'incentive', 'bonus', 'leave_encashment', 'gratuity', 'outstanding_advance',
        'advance_recovered', 'notice_recovery', 'other_recovery', 'other_dues', 'net_payable',
        'snapshot', 'status', 'requested_by',
    ];

    protected function casts(): array
    {
        return [
            'resignation_date' => 'date',
            'last_working_date' => 'date',
            'snapshot' => 'array',
            'pending_salary' => 'decimal:2',
            'incentive' => 'decimal:2',
            'bonus' => 'decimal:2',
            'leave_encashment' => 'decimal:2',
            'gratuity' => 'decimal:2',
            'outstanding_advance' => 'decimal:2',
            'advance_recovered' => 'decimal:2',
            'notice_recovery' => 'decimal:2',
            'other_recovery' => 'decimal:2',
            'other_dues' => 'decimal:2',
            'net_payable' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
