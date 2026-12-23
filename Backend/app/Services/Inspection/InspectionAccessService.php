<?php

namespace App\Services\Inspection;

use App\Models\Center;
use App\Models\Inspection;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;

final class InspectionAccessService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
    ) {}

    public function canViewModule(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isQaTeam()
            || $user->isEmployeeUser();
    }

    public function canInspect(User $user): bool
    {
        return $user->isCenterManager() || $user->isQaTeam();
    }

    public function canReviewInspection(User $user): bool
    {
        return $user->isCenterCoordinator();
    }

    public function canQaVerify(User $user): bool
    {
        return $user->isQaTeam();
    }

    public function canManageTemplates(User $user): bool
    {
        return $user->isAdmin();
    }

    public function canViewReports(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isQaTeam();
    }

    public function canSubmitRectification(User $user): bool
    {
        return $user->isCenterManager();
    }

    public function canReviewCorrectiveAction(User $user): bool
    {
        return $user->isQaTeam() || $user->isCenterCoordinator();
    }

    public function canChangeStage(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator();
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

    public function assertCanInspectCenter(User $user, int $centerId): Center
    {
        abort_unless($this->canInspect($user), 403);

        return $this->access->assertCanViewCenter($user, $centerId);
    }

    public function assertCanViewInspection(User $user, Inspection $inspection): void
    {
        abort_unless($this->canViewModule($user), 403);
        $this->access->assertCanViewCenter($user, (int) $inspection->center_id);

        if ($user->isEmployeeUser()) {
            $assigned = $inspection->correctiveActions()
                ->where('assigned_to_user_id', $user->id)
                ->exists();
            abort_unless($assigned, 403);
        }
    }
}
