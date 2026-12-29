<?php

namespace App\Services\Budget;

use App\Models\User;
use App\Services\OrganizationAccessService;

final class CenterBudgetAccess
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function canView(User $user): bool
    {
        return $user->isCenterManager()
            || $user->isCenterCoordinator()
            || $user->isDirector()
            || $user->isFinanceTeam()
            || $user->isAdmin();
    }

    public function canRequestFunds(User $user): bool
    {
        return $user->isCenterManager() || $user->isAdmin();
    }

    public function canCoordinate(User $user): bool
    {
        return $user->isCenterCoordinator() || $user->isAdmin();
    }

    public function canApprove(User $user): bool
    {
        return $user->isDirector() || $user->isAdmin();
    }

    public function canCredit(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canRecordIncome(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canRequestWithdrawal(User $user): bool
    {
        return $user->isDirector() || $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canExecuteWithdrawal(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canAuthorizeReversal(User $user): bool
    {
        return $user->isDirector() || $user->isAdmin();
    }

    public function canExecuteReversal(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    public function canVerifyOpening(User $user): bool
    {
        return $user->isDirector() || $user->isAdmin();
    }

    public function assertView(User $user): void
    {
        abort_unless($this->canView($user), 403);
    }

    public function assertCenter(User $user, int $centerId): void
    {
        $this->assertView($user);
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
