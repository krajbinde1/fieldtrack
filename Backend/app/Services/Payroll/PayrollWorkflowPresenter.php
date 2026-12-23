<?php

namespace App\Services\Payroll;

use App\Enums\UserRole;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Center;
use App\Models\PayrollAuditLog;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Shapes payroll requests for the mobile approval screens: names, stage,
 * whether the viewer may decide, and an approval timeline from the audit log.
 */
final class PayrollWorkflowPresenter
{
    /** @var array<int, User|null> */
    private array $users = [];

    /** @var array<int, string> */
    private array $approverNames = [];

    public function __construct(private readonly PayrollAccess $access) {}

    public const CORRECTION_PENDING = ['pending_coordinator', 'pending_director'];

    public const CORRECTION_REJECTED = ['rejected_coordinator', 'rejected_director'];

    public const RUN_PENDING = [PayrollRun::PENDING_COORDINATOR, PayrollRun::PENDING_DIRECTOR];

    public const RUN_APPROVED = [PayrollRun::APPROVED, PayrollRun::PARTIALLY_PAID, PayrollRun::PAID];

    public const RUN_REJECTED = [PayrollRun::REJECTED, PayrollRun::RETURNED];

    public const ADVANCE_PENDING = [SalaryAdvanceRequest::PENDING_MANAGER, SalaryAdvanceRequest::PENDING_COORDINATOR, SalaryAdvanceRequest::PENDING_DIRECTOR];

    public const ADVANCE_APPROVED = [SalaryAdvanceRequest::APPROVED, SalaryAdvanceRequest::PAID, SalaryAdvanceRequest::RECOVERING, SalaryAdvanceRequest::RECOVERED];

    public const ADVANCE_REJECTED = [SalaryAdvanceRequest::REJECTED, SalaryAdvanceRequest::CANCELLED];

    /**
     * @return list<string>|null
     */
    public static function statusFilter(string $type, ?string $tab): ?array
    {
        return match ($type.':'.($tab ?? 'all')) {
            'correction:pending' => self::CORRECTION_PENDING,
            'correction:approved' => ['approved'],
            'correction:rejected' => self::CORRECTION_REJECTED,
            'run:pending' => self::RUN_PENDING,
            'run:approved' => self::RUN_APPROVED,
            'run:rejected' => self::RUN_REJECTED,
            'advance:pending' => self::ADVANCE_PENDING,
            'advance:approved' => self::ADVANCE_APPROVED,
            'advance:rejected' => self::ADVANCE_REJECTED,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function correction(User $viewer, AttendanceCorrectionRequest $row, bool $withTimeline = true): array
    {
        $stage = match ($row->status) {
            'pending_coordinator' => 'center',
            'pending_director' => 'director',
            default => null,
        };
        $requester = $this->user($row->requested_by);

        return [
            'id' => $row->id,
            'type' => 'correction',
            'employee_id' => $row->employee_id,
            'employee_name' => $row->employee?->full_name,
            'center_id' => $row->center_id,
            'center_name' => $row->center?->name,
            'attendance_date' => $row->attendance_date?->toDateString(),
            'original_status' => $row->original_status,
            'original_punch_in' => $row->original_punch_in,
            'original_punch_out' => $row->original_punch_out,
            'requested_status' => $row->requested_status,
            'requested_punch_in' => $row->requested_punch_in,
            'requested_punch_out' => $row->requested_punch_out,
            'reason' => $row->reason,
            'has_evidence' => filled($row->evidence_path),
            'status' => $row->status,
            'status_group' => $this->group($row->status, self::CORRECTION_PENDING, ['approved'], self::CORRECTION_REJECTED),
            'status_label' => $this->correctionLabel($row->status),
            'rejection_reason' => $row->rejection_reason,
            'submitted_by' => $requester?->name,
            'submitted_by_role' => $this->roleLabel($requester?->role),
            'submitted_at' => $row->created_at?->toIso8601String(),
            'pending_with' => $this->pendingWith($stage, (int) $row->center_id),
            'can_decide' => $this->access->canDecideStage($viewer, $stage, (int) $row->center_id, $row->requested_by === null ? null : (int) $row->requested_by)
                && (int) $viewer->employee_id !== (int) $row->employee_id,
            'timeline' => $withTimeline ? $this->timeline('AttendanceCorrectionRequest', (int) $row->id) : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function run(User $viewer, PayrollRun $run, bool $withTimeline = true): array
    {
        $stage = match ($run->status) {
            PayrollRun::PENDING_COORDINATOR => 'center',
            PayrollRun::PENDING_DIRECTOR => 'director',
            default => null,
        };
        $totals = $run->totals ?? [];
        $submitter = $this->user($run->submitted_by);
        $deductions = Money::fromMinor(
            Money::minor($totals['attendance_deduction'] ?? 0)
            + Money::minor($totals['statutory_deduction'] ?? 0)
            + Money::minor($totals['other_deductions'] ?? 0)
        );
        $paid = in_array($run->status, [PayrollRun::PARTIALLY_PAID, PayrollRun::PAID], true);

        return [
            'id' => $run->id,
            'type' => 'run',
            'center_id' => $run->center_id,
            'center_name' => $run->center?->name,
            'year' => (int) $run->year,
            'month' => (int) $run->month,
            'employees' => (int) ($totals['employees'] ?? $totals['eligible_employees'] ?? 0),
            'gross' => (string) ($totals['gross'] ?? '0.00'),
            'deductions' => $deductions,
            'advance_recovery' => (string) ($totals['advance_recovery'] ?? '0.00'),
            'net_payable' => (string) ($totals['net_payable'] ?? '0.00'),
            'status' => $run->status,
            'status_group' => $this->group($run->status, self::RUN_PENDING, self::RUN_APPROVED, self::RUN_REJECTED),
            'status_label' => $this->runLabel($run->status),
            'payment_status' => $paid ? ($run->status === PayrollRun::PAID ? 'paid' : 'partially_paid') : ($run->status === PayrollRun::APPROVED ? 'pending_payment' : null),
            'editable' => in_array($run->status, [PayrollRun::DRAFT, PayrollRun::ATTENDANCE_PENDING, PayrollRun::ATTENDANCE_VERIFIED, PayrollRun::SALARY_CALCULATED, PayrollRun::RETURNED, PayrollRun::REJECTED], true),
            'submitted_by' => $submitter?->name,
            'submitted_by_role' => $this->roleLabel($submitter?->role),
            'submitted_at' => $run->submitted_at?->toIso8601String(),
            'updated_at' => $run->updated_at?->toIso8601String(),
            'pending_with' => $this->pendingWith($stage, (int) $run->center_id),
            'can_decide' => $this->access->canDecideStage($viewer, $stage, (int) $run->center_id, $run->submitted_by === null ? null : (int) $run->submitted_by),
            'timeline' => $withTimeline ? $this->timeline('PayrollRun', (int) $run->id) : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function advance(User $viewer, SalaryAdvanceRequest $row, bool $withTimeline = true): array
    {
        $stage = match ($row->status) {
            SalaryAdvanceRequest::PENDING_MANAGER => 'manager',
            SalaryAdvanceRequest::PENDING_COORDINATOR => 'center',
            SalaryAdvanceRequest::PENDING_DIRECTOR => 'director',
            default => null,
        };
        $requester = $this->user($row->requested_by);

        return [
            'id' => $row->id,
            'type' => 'advance',
            'employee_id' => $row->employee_id,
            'employee_name' => $row->employee?->full_name,
            'center_id' => $row->center_id,
            'center_name' => $row->center?->name,
            'requested_amount' => (string) $row->requested_amount,
            'approved_amount' => $row->approved_amount === null ? null : (string) $row->approved_amount,
            'reason' => $row->reason,
            'recovery_method' => $row->recovery_method,
            'installments' => $row->installments,
            'has_document' => filled($row->document_path),
            'request_date' => $row->created_at?->toDateString(),
            'status' => $row->status,
            'status_group' => $this->group($row->status, self::ADVANCE_PENDING, self::ADVANCE_APPROVED, self::ADVANCE_REJECTED),
            'status_label' => $this->advanceLabel($row->status),
            'payment_status' => match ($row->status) {
                SalaryAdvanceRequest::APPROVED => 'pending_payment',
                SalaryAdvanceRequest::PAID, SalaryAdvanceRequest::RECOVERING, SalaryAdvanceRequest::RECOVERED => 'paid',
                default => null,
            },
            'submitted_by' => $requester?->name,
            'submitted_by_role' => $this->roleLabel($requester?->role),
            'submitted_at' => $row->created_at?->toIso8601String(),
            'pending_with' => $this->pendingWith($stage, (int) $row->center_id),
            'can_decide' => $this->access->canDecideStage($viewer, $stage, (int) $row->center_id, $row->requested_by === null ? null : (int) $row->requested_by)
                && (int) $viewer->employee_id !== (int) $row->employee_id,
            'timeline' => $withTimeline ? $this->timeline('SalaryAdvanceRequest', (int) $row->id) : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timeline(string $subjectType, int $subjectId): array
    {
        return PayrollAuditLog::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->orderBy('id')
            ->get()
            ->filter(fn (PayrollAuditLog $log): bool => $this->actionLabel($log->action) !== null)
            ->map(function (PayrollAuditLog $log): array {
                $actor = $this->user($log->actor_id);
                $label = (string) $this->actionLabel($log->action);

                return [
                    'action' => $log->action,
                    'label' => $label,
                    'outcome' => match (true) {
                        str_contains($log->action, 'reject') => 'rejected',
                        str_contains($log->action, 'return') => 'returned',
                        str_contains($log->action, 'approv') => 'approved',
                        str_contains($log->action, 'paid') => 'paid',
                        default => 'submitted',
                    },
                    'actor_name' => $actor?->name,
                    'actor_role' => $this->roleLabel($log->actor_role),
                    'reason' => $log->reason,
                    'status' => is_array($log->new_value) ? ($log->new_value['status'] ?? null) : null,
                    'at' => $log->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }

    public function roleLabel(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        return UserRole::tryFromMixed($role)->label();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function pendingWith(?string $stage, int $centerId): ?array
    {
        if ($stage === null) {
            return null;
        }
        if ($stage === 'center') {
            $names = $this->approverNames[$centerId] ??= $this->centerApproverNames($centerId);

            return [
                'stage' => 'center',
                'label' => 'Center Coordinator / Project Manager',
                'names' => $names,
                'configuration_error' => $names === '' ? 'No Center Coordinator or Project Manager is assigned to this center.' : null,
            ];
        }

        return [
            'stage' => $stage,
            'label' => $stage === 'director' ? 'Director' : 'Center Manager',
            'names' => '',
            'configuration_error' => null,
        ];
    }

    private function centerApproverNames(int $centerId): string
    {
        $center = Center::query()->find($centerId);
        if ($center === null) {
            return '';
        }

        return $this->access->centerApprovers($center)
            ->map(fn (User $user): string => $user->name.' ('.$this->roleLabel($user->role).')')
            ->implode(', ');
    }

    private function user(mixed $id): ?User
    {
        if ($id === null) {
            return null;
        }
        $id = (int) $id;
        if (! array_key_exists($id, $this->users)) {
            $this->users[$id] = User::query()->find($id);
        }

        return $this->users[$id];
    }

    /**
     * @param  list<string>  $pending
     * @param  list<string>  $approved
     * @param  list<string>  $rejected
     */
    private function group(string $status, array $pending, array $approved, array $rejected): string
    {
        return match (true) {
            in_array($status, $pending, true) => 'pending',
            in_array($status, $approved, true) => 'approved',
            in_array($status, $rejected, true) => 'rejected',
            default => 'draft',
        };
    }

    private function actionLabel(string $action): ?string
    {
        return match ($action) {
            'attendance_correction_submitted' => 'Correction submitted',
            'attendance_correction_approved' => 'Correction approved',
            'attendance_correction_rejected' => 'Correction rejected',
            'payroll_prepared' => 'Salary draft prepared',
            'attendance_verified' => 'Attendance verified',
            'payroll_generated' => 'Salary calculated (draft saved)',
            'payroll_reopened' => 'Salary sheet reopened',
            'payroll_submitted' => 'Salary sheet submitted',
            'payroll_approve' => 'Salary sheet approved',
            'payroll_reject' => 'Salary sheet rejected',
            'payroll_return' => 'Returned for revision',
            'advance_requested' => 'Advance requested',
            'advance_approve' => 'Advance approved',
            'advance_reject' => 'Advance rejected',
            'advance_paid' => 'Advance paid',
            default => null,
        };
    }

    private function correctionLabel(string $status): string
    {
        return match ($status) {
            'pending_coordinator' => 'Pending center approval',
            'pending_director' => 'Pending director approval',
            'approved' => 'Approved',
            'rejected_coordinator' => 'Rejected at center level',
            'rejected_director' => 'Rejected by director',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    private function runLabel(string $status): string
    {
        return match ($status) {
            PayrollRun::DRAFT, PayrollRun::ATTENDANCE_PENDING, PayrollRun::ATTENDANCE_VERIFIED => 'Draft',
            PayrollRun::SALARY_CALCULATED => 'Draft (calculated)',
            PayrollRun::PENDING_COORDINATOR => 'Pending center approval',
            PayrollRun::PENDING_DIRECTOR => 'Pending director approval',
            PayrollRun::APPROVED => 'Approved, pending payment',
            PayrollRun::PARTIALLY_PAID => 'Partially paid',
            PayrollRun::PAID => 'Paid',
            PayrollRun::REJECTED => 'Rejected',
            PayrollRun::RETURNED => 'Returned for revision',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    private function advanceLabel(string $status): string
    {
        return match ($status) {
            SalaryAdvanceRequest::PENDING_MANAGER => 'Pending center manager',
            SalaryAdvanceRequest::PENDING_COORDINATOR => 'Pending center approval',
            SalaryAdvanceRequest::PENDING_DIRECTOR => 'Pending director approval',
            SalaryAdvanceRequest::APPROVED => 'Approved, pending payment',
            SalaryAdvanceRequest::PAID => 'Paid',
            SalaryAdvanceRequest::RECOVERING => 'Paid, recovery in progress',
            SalaryAdvanceRequest::RECOVERED => 'Fully recovered',
            SalaryAdvanceRequest::REJECTED => 'Rejected',
            SalaryAdvanceRequest::CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    public function many(User $viewer, Collection $rows, string $type, bool $withTimeline = true): array
    {
        return $rows->map(fn ($row): array => match ($type) {
            'correction' => $this->correction($viewer, $row, $withTimeline),
            'run' => $this->run($viewer, $row, $withTimeline),
            default => $this->advance($viewer, $row, $withTimeline),
        })->values()->all();
    }
}
