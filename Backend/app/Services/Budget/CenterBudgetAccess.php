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
        return false;
    }

    public function canInitiateFundRaiseRequest(User $user): bool
    {
        return false;
    }

    public function canCoordinate(User $user): bool
    {
        return $user->isCenterCoordinator();
    }

    public function canApprove(User $user): bool
    {
        return $user->isDirector();
    }

    public function fundRequestWorkflowEnabled(): bool
    {
        return false;
    }

    public function canAcknowledgeFundCredit(User $user): bool
    {
        return $user->isDirector() || $user->isCenterCoordinator();
    }

    public function canAcknowledgeFundReturn(User $user): bool
    {
        return $user->isDirector() || $user->isCenterCoordinator();
    }

    public function canCredit(User $user): bool
    {
        return $user->isFinanceTeam();
    }

    public function canAuthorizeDirectFund(User $user): bool
    {
        return false;
    }

    public function canRecordIncome(User $user): bool
    {
        return $user->isFinanceTeam();
    }

    public function canRequestWithdrawal(User $user): bool
    {
        return $user->isDirector() || $user->isCenterManager();
    }

    public function canExecuteWithdrawal(User $user): bool
    {
        return $user->isFinanceTeam();
    }

    public function canAuthorizeReversal(User $user): bool
    {
        return $user->isDirector();
    }

    public function canExecuteReversal(User $user): bool
    {
        return $user->isFinanceTeam();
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
