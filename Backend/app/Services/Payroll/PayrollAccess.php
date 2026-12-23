<?php

namespace App\Services\Payroll;

use App\Models\Center;
use App\Models\Employee;
use App\Models\PayrollEmployeeLine;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class PayrollAccess
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canOpen(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isCenterCoordinator()
            || $user->isProjectHead()
            || $user->isCenterManager()
            || $user->isFinanceTeam()
            || $user->isEmployeeUser();
    }

    /**
     * Center Coordinators and Project Managers share the center-level approval stage.
     */
    public function isCenterApprover(User $user): bool
    {
        return $user->isCenterCoordinator() || $user->isProjectHead();
    }

    /**
     * @return Collection<int, User>
     */
    public function centerApprovers(Center $center): Collection
    {
        return $center->coordinators()->where('users.is_active', true)->get()
            ->merge($center->projectHeads()->where('users.is_active', true)->get())
            ->unique('id')
            ->values();
    }

    public function assertCenterApproverAssigned(int $centerId): void
    {
        $center = Center::query()->findOrFail($centerId);
        if ($this->centerApprovers($center)->isEmpty()) {
            throw new PayrollException('No Center Coordinator or Project Manager is assigned to this center. Assign one before this request can move to approval.');
        }
    }

    /**
     * Whether the user may decide the stage a payroll request is waiting at.
     * Stages: center (coordinator or project manager), director, manager.
     */
    public function canDecideStage(User $user, ?string $stage, int $centerId, ?int $requestedBy = null): bool
    {
        if ($stage === null || ! $this->allowsCenter($user, $centerId)) {
            return false;
        }
        if ($requestedBy !== null && $requestedBy === (int) $user->id) {
            return false;
        }

        return match ($stage) {
            'center' => $this->isCenterApprover($user),
            'director' => $user->isDirector(),
            'manager' => $user->isCenterManager(),
            default => false,
        };
    }

    public function canConfigure(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
    }

    public function canManageBank(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector() || $user->isCenterManager();
    }

    public function canGenerate(User $user): bool
    {
        return $user->isCenterManager();
    }

    public function canVerify(User $user): bool
    {
        return $this->isCenterApprover($user);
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
        if ($user->is_play_review && ! Center::query()->whereKey($centerId)->where('is_play_review', true)->exists()) {
            return false;
        }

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

    public function applyCenterAssignment(Builder $query, int $centerId): Builder
    {
        return $query->where(function (Builder $inner) use ($centerId): void {
            $inner->where('center_id', $centerId)
                ->orWhereHas('assignedCenters', fn (Builder $centers) => $centers->where('centers.id', $centerId));
        });
    }

    /**
     * @return Collection<int, Employee>
     */
    public function employeesForCenter(User $user, int $centerId, int $limit = 200, string $scope = 'all'): Collection
    {
        $this->assertCenter($user, $centerId);

        return Employee::query()
            ->tap(fn (Builder $query) => $this->applyCenterAssignment($query, $centerId))
            ->when($scope === 'active', fn (Builder $query) => $query->where('status', true))
            ->when($scope === 'former', fn (Builder $query) => $query->where('status', false))
            ->orderBy('full_name')
            ->limit($limit)
            ->get();
    }

    public function assertEmployeeAtCenter(User $user, Employee $employee, int $centerId): void
    {
        $this->assertCenter($user, $centerId);
        if (! $employee->isAssignedToCenter($centerId)) {
            throw new PayrollException('This employee is not assigned to the selected center.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function resolveCenterId(array $data, Employee $employee): int
    {
        $centerId = (int) ($data['center_id'] ?? 0);

        return $centerId > 0 ? $centerId : (int) $employee->center_id;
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
