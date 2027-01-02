<?php

namespace App\Services\Inspection;

use App\Models\Center;
use App\Models\Inspection;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;

final class InspectionAccessService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly InspectionApplicabilityService $applicability,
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

    public function eligibleCenterQuery(User $user): Builder
    {
        return $this->centerQuery($user)->whereHas('scheme', function (Builder $scheme): void {
            $scheme->where(function (Builder $version): void {
                $version->whereNull('scheme_version')
                    ->orWhereRaw("TRIM(scheme_version) = ''")
                    ->orWhereRaw('LOWER(TRIM(scheme_version)) = ?', [strtolower(InspectionApplicabilityService::DDUGKY_2_SCHEME_VERSION)]);
            })->where(function (Builder $inner): void {
                $inner->whereNull('commenced_on')
                    ->orWhereDate('commenced_on', '>', '2025-03-31');
            });
        });
    }

    /**
     * @return list<int>
     */
    public function eligibleCenterIds(User $user): array
    {
        return $this->eligibleCenterQuery($user)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function hasEligibleCenters(User $user, ?int $centerId = null): bool
    {
        if (! $this->canViewModule($user) && ! $this->canViewReports($user)) {
            return false;
        }

        $centerId ??= app(AdminCenterContext::class)->centerFor($user)?->id;

        $query = $this->eligibleCenterQuery($user);
        if ($centerId !== null) {
            $query->whereKey($centerId);
        }

        return $query->exists();
    }

    public function assertEligibleCenter(Center $center): Center
    {
        abort_unless(
            $this->applicability->centerEligibleForDdugkyInspection($center),
            403,
            'Centre Inspection applies only to centers assigned to the DDU-GKY 2.0 scheme.',
        );

        return $center;
    }

    public function assertCanViewCenter(User $user, int $centerId): Center
    {
        abort_unless($this->canViewModule($user), 403);

        return $this->access->assertCanViewCenter($user, $centerId);
    }

    public function assertCanViewEligibleCenter(User $user, int $centerId): Center
    {
        return $this->assertEligibleCenter($this->assertCanViewCenter($user, $centerId));
    }

    public function assertCanInspectCenter(User $user, int $centerId): Center
    {
        abort_unless($this->canInspect($user), 403);

        return $this->assertEligibleCenter($this->access->assertCanViewCenter($user, $centerId));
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
