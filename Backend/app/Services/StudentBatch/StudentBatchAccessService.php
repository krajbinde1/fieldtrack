<?php

namespace App\Services\StudentBatch;

use App\Enums\CenterStaffRole;
use App\Models\Admission;
use App\Models\Center;
use App\Models\InspectionBatch;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;

final class StudentBatchAccessService
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canViewModule(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $this->isTrainer($user)
            || $this->isMis($user);
    }

    public function canManage(User $user): bool
    {
        return $user->isAdmin() || $user->isCenterManager() || $this->isMis($user);
    }

    public function canRecordAttendance(User $user): bool
    {
        return $this->canManage($user) || $this->isTrainer($user);
    }

    public function isTrainer(User $user): bool
    {
        return $user->isEmployeeUser() && $user->employee?->staff_role === CenterStaffRole::Trainer->value;
    }

    public function isMis(User $user): bool
    {
        return $user->isEmployeeUser() && $user->employee?->staff_role === CenterStaffRole::Mis->value;
    }

    public function centerQuery(User $user): Builder
    {
        return $this->access->centerQuery($user);
    }

    public function assertCanViewCenter(User $user, int $centerId): Center
    {
        abort_unless($this->canViewModule($user), 403);

        return $this->access->assertCanViewCenter($user, $centerId);
    }

    public function studentQuery(User $user): Builder
    {
        $query = Admission::query()->where('status', 'confirmed');
        $centerIds = $this->access->visibleCenterIds($user);
        if ($centerIds !== null) {
            $query->whereIn('center_id', $centerIds);
        }

        if ($this->isTrainer($user)) {
            $employeeId = (int) $user->employee_id;
            $query->whereHas('inspectionBatches.trainers', fn (Builder $trainer) => $trainer->where('employees.id', $employeeId));
        }

        return $query;
    }

    public function assertCanViewStudent(User $user, Admission $admission): Admission
    {
        abort_unless($this->canViewModule($user), 403);
        abort_unless($admission->status?->value === 'confirmed' || $admission->status === 'confirmed', 404);
        $this->access->assertCanViewCenter($user, (int) $admission->center_id);
        if ($this->isTrainer($user)) {
            abort_unless($this->studentQuery($user)->whereKey($admission->id)->exists(), 403);
        }

        return $admission;
    }

    public function assertCanViewBatch(User $user, InspectionBatch $batch): InspectionBatch
    {
        $this->assertCanViewCenter($user, (int) $batch->center_id);
        if ($this->isTrainer($user)) {
            abort_unless($batch->trainers()->where('employees.id', $user->employee_id)->exists(), 403);
        }

        return $batch;
    }
}
