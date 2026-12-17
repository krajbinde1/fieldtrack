<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\PayrollEmployeeLine;
use App\Models\User;
use App\Services\OrganizationAccessService;

final class PayrollAccess
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canOpen(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isFinanceTeam()
            || $user->isEmployeeUser();
    }

    public function canConfigure(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
    }

    public function canGenerate(User $user): bool
    {
        return $user->isCenterManager();
    }

    public function canVerify(User $user): bool
    {
        return $user->isCenterCoordinator();
    }

    public function canFinallyApprove(User $user): bool
    {
        return $user->isDirector();
    }

    public function canPay(User $user): bool
    {
        return $user->isFinanceTeam();
    }

    public function canSeeFullBank(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector() || $user->isFinanceTeam();
    }

    public function allowsCenter(User $user, int $centerId): bool
    {
        if ($user->isEmployeeUser()) {
            return (int) $user->employee?->center_id === $centerId;
        }

        $ids = $this->access->visibleCenterIds($user);

        return $ids === null || in_array($centerId, $ids, true);
    }

    public function assertCenter(User $user, int $centerId): void
    {
        if (! $this->allowsCenter($user, $centerId)) {
            throw new PayrollException('You cannot access payroll for this center.');
        }
    }

    public function assertOwnEmployee(User $user, Employee $employee): void
    {
        if ($user->isEmployeeUser() && (int) $user->employee_id !== (int) $employee->id) {
            throw new PayrollException('You can only access your own salary records.');
        }
    }

    public function canViewLine(User $user, PayrollEmployeeLine $line): bool
    {
        $line->loadMissing('run', 'employee');
        if ($user->isEmployeeUser()) {
            return (int) $user->employee_id === (int) $line->employee_id
                && $line->payment_status === 'paid';
        }

        return $this->allowsCenter($user, (int) $line->run->center_id);
    }

    /**
     * @return list<int>|null
     */
    public function centerIds(User $user): ?array
    {
        if ($user->isEmployeeUser()) {
            return $user->employee?->center_id ? [(int) $user->employee->center_id] : [];
        }

        return $this->access->visibleCenterIds($user);
    }
}
