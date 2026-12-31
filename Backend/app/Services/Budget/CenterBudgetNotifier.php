<?php

namespace App\Services\Budget;

use App\Models\Center;
use App\Models\User;
use App\Services\Notifications\WalletNotifier;
use Illuminate\Support\Collection;

final class CenterBudgetNotifier
{
    public function __construct(private readonly WalletNotifier $notifier) {}

    public function insufficientBudget(Center $center, string $available, string $requested, string $shortfall): void
    {
        $managers = $this->notifier->managers($center);
        $coordinators = $center->coordinators()->where('is_active', true)->get();
        $this->notifier->notifyUsers(
            $managers->merge($coordinators)->unique('id'),
            'center_budget_insufficient',
            'center-budget-short:'.$center->id.':'.$shortfall,
            'Insufficient center budget',
            $center->name.' has available budget ₹'.$available.'. Requested ₹'.$requested.'. Shortfall ₹'.$shortfall.'.',
            '/center-budget?center_id='.$center->id,
            ['center_id' => (string) $center->id],
        );
    }

    public function fundRequirement(Center $center, int $requestId, string $amount): void
    {
        $this->notifyCenterRole(
            $center->coordinators()->where('is_active', true)->get(),
            'fund_requirement_created',
            'fund-req:'.$requestId.':created',
            'New fund requirement',
            $center->name.' requested ₹'.$amount.'.',
            '/center-budget/requests/'.$requestId,
            $center->id,
        );
    }

    public function submittedToDirector(Center $center, int $requestId, string $amount): void
    {
        $this->notifyCenterRole(
            $center->directors()->where('is_active', true)->get(),
            'fund_request_submitted',
            'fund-req:'.$requestId.':director',
            'Fund request submitted to Director',
            $center->name.' fund request of ₹'.$amount.' is pending Director approval.',
            '/center-budget/requests/'.$requestId,
            $center->id,
        );
    }

    public function requestApproved(Center $center, int $requestId, string $amount): void
    {
        $users = $this->notifier->managers($center)
            ->merge($center->coordinators()->where('is_active', true)->get());
        $this->notifyCenterRole(
            $users,
            'fund_request_approved',
            'fund-req:'.$requestId.':approved',
            'Fund request approved',
            $center->name.' fund request of ₹'.$amount.' is approved and pending Finance credit.',
            '/center-budget/requests/'.$requestId,
            $center->id,
        );
        $finance = User::query()->where('role', 'finance_team')->where('is_active', true)->get()
            ->filter(fn (User $user): bool => $user->financeCenters()->whereKey($center->id)->exists() || $user->financeCenters()->count() === 0);
        $this->notifyCenterRole(
            $finance,
            'fund_pending_credit',
            'fund-req:'.$requestId.':pending-credit',
            'Approved fund pending Finance credit',
            $center->name.' approved fund of ₹'.$amount.' is pending budget credit.',
            '/admin/center-budget?section=credits',
            $center->id,
        );
    }

    public function requestRejected(Center $center, int $requestId, string $reason): void
    {
        $users = $this->notifier->managers($center)
            ->merge($center->coordinators()->where('is_active', true)->get());
        $finance = User::query()->where('role', 'finance_team')->where('is_active', true)->get()
            ->filter(fn (User $user): bool => $user->financeCenters()->whereKey($center->id)->exists() || $user->financeCenters()->count() === 0);
        $this->notifyCenterRole(
            $users->merge($finance)->unique('id'),
            'fund_request_rejected',
            'fund-req:'.$requestId.':rejected',
            'Fund request rejected',
            $center->name.' fund request was rejected. '.$reason,
            '/center-budget/requests/'.$requestId,
            $center->id,
        );
    }

    public function requestReturned(Center $center, int $requestId, string $reason): void
    {
        $this->notifyCenterRole(
            $this->notifier->managers($center),
            'fund_request_returned',
            'fund-req:'.$requestId.':returned',
            'Fund request returned for correction',
            $center->name.' fund request was returned. '.$reason,
            '/center-budget/requests/'.$requestId,
            $center->id,
        );
    }

    public function budgetCredited(Center $center, int $requestId, string $amount): void
    {
        $users = $this->notifier->managers($center)
            ->merge($center->coordinators()->where('is_active', true)->get());
        $this->notifyCenterRole(
            $users,
            'budget_credited',
            'fund-req:'.$requestId.':credited:'.$amount,
            'Budget successfully credited',
            $center->name.' received company fund credit of ₹'.$amount.'.',
            '/center-budget?center_id='.$center->id,
            $center->id,
        );
    }

    public function incomeRecorded(Center $center, int $incomeId, string $amount): void
    {
        $users = $this->notifier->managers($center)
            ->merge($center->coordinators()->where('is_active', true)->get());
        $this->notifyCenterRole(
            $users,
            'income_recorded',
            'income:'.$incomeId,
            'Income successfully recorded',
            $center->name.' income of ₹'.$amount.' was credited to the center budget.',
            '/center-budget?center_id='.$center->id,
            $center->id,
        );
    }

    public function withdrawalApprovalRequired(Center $center, int $requestId, string $amount): void
    {
        $this->notifyCenterRole(
            $center->directors()->where('is_active', true)->get(),
            'withdrawal_approval_required',
            'wd-req:'.$requestId.':director',
            'Withdrawal approval required',
            $center->name.' withdrawal of ₹'.$amount.' is pending Director approval.',
            '/center-budget/withdrawals/'.$requestId,
            $center->id,
        );
    }

    public function withdrawalCompleted(Center $center, int $withdrawalId, string $amount): void
    {
        $users = $this->notifier->watchers($center);
        $this->notifyCenterRole(
            $users,
            'withdrawal_completed',
            'wd:'.$withdrawalId,
            'Withdrawal successfully completed',
            $center->name.' withdrawal of ₹'.$amount.' to the company was completed.',
            '/center-budget?center_id='.$center->id,
            $center->id,
        );
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function notifyCenterRole(Collection $users, string $type, string $dedupe, string $title, string $body, string $route, int $centerId): void
    {
        $this->notifier->notifyUsers($users, $type, $dedupe, $title, $body, $route, [
            'center_id' => (string) $centerId,
        ]);
    }
}
