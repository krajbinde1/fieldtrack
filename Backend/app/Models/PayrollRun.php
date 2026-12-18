<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    public const DRAFT = 'draft';

    public const ATTENDANCE_PENDING = 'attendance_pending';

    public const ATTENDANCE_VERIFIED = 'attendance_verified';

    public const SALARY_CALCULATED = 'salary_calculated';

    public const PENDING_COORDINATOR = 'pending_coordinator';

    public const PENDING_DIRECTOR = 'pending_director';

    public const APPROVED = 'approved_pending_payment';

    public const PARTIALLY_PAID = 'partially_paid';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    public const RETURNED = 'returned';

    protected $fillable = [
        'center_id', 'year', 'month', 'status', 'structure_method', 'calendar_days',
        'settings_snapshot', 'totals', 'submitted_by', 'submitted_at', 'early_exception_reason', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'settings_snapshot' => 'array',
            'totals' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollEmployeeLine::class);
    }

    public function locked(): bool
    {
        return in_array($this->status, [self::APPROVED, self::PARTIALLY_PAID, self::PAID], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::DRAFT => 'Draft',
            self::ATTENDANCE_PENDING => 'Attendance Verification Pending',
            self::ATTENDANCE_VERIFIED => 'Attendance Verified',
            self::SALARY_CALCULATED => 'Pending Center Manager Verification',
            self::PENDING_COORDINATOR => 'Pending Coordinator Approval',
            self::PENDING_DIRECTOR => 'Pending Director Approval',
            self::APPROVED => 'Approved – Pending Payment',
            self::PARTIALLY_PAID => 'Partially Paid',
            self::PAID => 'Paid',
            self::RETURNED => 'Returned for Correction',
            self::REJECTED => 'Returned for Correction',
            default => str_replace('_', ' ', (string) $this->status),
        };
    }

    public function responsibleRole(): string
    {
        return match ($this->status) {
            self::ATTENDANCE_PENDING, self::ATTENDANCE_VERIFIED, self::SALARY_CALCULATED, self::DRAFT, self::RETURNED, self::REJECTED => 'Center Manager',
            self::PENDING_COORDINATOR => 'Center Coordinator',
            self::PENDING_DIRECTOR => 'Director',
            self::APPROVED, self::PARTIALLY_PAID => 'Finance Team',
            self::PAID => 'Complete',
            default => 'Center Manager',
        };
    }

    public function nextAction(): string
    {
        return match ($this->status) {
            self::ATTENDANCE_PENDING => 'Verify attendance for this month.',
            self::ATTENDANCE_VERIFIED => 'Calculate salary and deductions.',
            self::SALARY_CALCULATED, self::DRAFT => 'Center Manager verifies the sheet and forwards it to the coordinator.',
            self::RETURNED, self::REJECTED => 'Correct the returned payroll, then verify it again.',
            self::PENDING_COORDINATOR => 'Center Coordinator approves or returns the payroll.',
            self::PENDING_DIRECTOR => 'Director gives final approval or returns the payroll.',
            self::APPROVED, self::PARTIALLY_PAID => 'Finance Team records the approved salary payment.',
            self::PAID => 'Payroll is paid. No further approval is required.',
            default => 'Select the payroll month and center.',
        };
    }

    public function workflowIndex(): int
    {
        return match ($this->status) {
            self::ATTENDANCE_PENDING => 2,
            self::ATTENDANCE_VERIFIED => 3,
            self::SALARY_CALCULATED, self::DRAFT, self::RETURNED, self::REJECTED => 4,
            self::PENDING_COORDINATOR => 5,
            self::PENDING_DIRECTOR => 6,
            self::APPROVED, self::PARTIALLY_PAID => 7,
            self::PAID => 8,
            default => 1,
        };
    }
}
