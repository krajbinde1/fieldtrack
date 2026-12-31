<?php

namespace App\Services\Expenses;

use App\Models\User;
use App\Services\OrganizationAccessService;

final class ExpenseInterestAccess
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canView(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager();
    }

    public function canRecord(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canChangeRate(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
    }

    public function canAuthorizeReversal(User $user): bool
    {
        return $user->isAdmin() || $user->isDirector();
    }

    public function assertCenter(User $user, int $centerId): void
    {
        abort_unless($this->canView($user), 403);
        abort_unless($this->access->centerQuery($user)->whereKey($centerId)->exists(), 403);
    }

    /**
     * @return list<int>
     */
    public function centerIds(User $user): array
    {
        return $this->access->centerQuery($user)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}
