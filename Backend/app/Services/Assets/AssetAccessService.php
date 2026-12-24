<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\Center;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Database\Eloquent\Builder;

final class AssetAccessService
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canViewModule(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isEmployeeUser()
            || $user->isFinanceTeam()
            || $user->isQaTeam();
    }

    public function canManageRegister(User $user): bool
    {
        return $user->isAdmin() || $user->isCenterManager();
    }

    public function canManageLocations(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager();
    }

    public function canVerify(User $user): bool
    {
        return $this->canManageRegister($user) || $user->isCenterCoordinator() || $user->isQaTeam();
    }

    public function canViewPurchase(User $user): bool
    {
        return $user->isAdmin()
            || $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager()
            || $user->isFinanceTeam();
    }

    public function canApprove(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
    }

    public function canConfigure(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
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

    public function assertCanViewAsset(User $user, Asset $asset): Asset
    {
        abort_unless($this->canViewModule($user), 403);

        if ($user->isEmployeeUser() && ! $user->isCenterManager()) {
            $owns = $asset->allocations()
                ->where('employee_id', $user->employee_id)
                ->where('status', 'allocated')
                ->exists();
            if ($owns) {
                return $asset;
            }
        }

        $this->access->assertCanViewCenter($user, (int) $asset->center_id);

        return $asset;
    }
}
