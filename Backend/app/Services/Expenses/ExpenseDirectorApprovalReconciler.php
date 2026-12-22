<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\ExpenseClaim;
use App\Services\Notifications\ExpensePushNotifier;
use Illuminate\Support\Collection;

final class ExpenseDirectorApprovalReconciler
{
    public function __construct(
        private readonly ExpenseDirectorApprovals $directorApprovals,
        private readonly ExpenseClaimService $claims,
        private readonly ExpensePushNotifier $notifier,
    ) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function findAffectedClaims(): Collection
    {
        return ExpenseClaim::query()
            ->with(['center.directors', 'approvals', 'createdBy'])
            ->where(function ($query): void {
                $query->where('status', ExpenseClaimStatus::PendingDirector->value)
                    ->orWhere(function ($inner): void {
                        $inner->where('status', ExpenseClaimStatus::Approved->value)
                            ->where('payment_status', ExpensePaymentStatus::Unpaid->value);
                    });
            })
            ->where('status', '!=', ExpenseClaimStatus::Rejected->value)
            ->orderBy('id')
            ->get()
            ->filter(fn (ExpenseClaim $claim): bool => $this->isAffected($claim))
            ->values()
            ->map(fn (ExpenseClaim $claim): array => $this->describe($claim));
    }

    public function isAffected(ExpenseClaim $claim): bool
    {
        if ($claim->payment_status === ExpensePaymentStatus::Paid
            || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet) {
            return false;
        }

        if ($this->directorApprovals->rejection($claim) instanceof \App\Models\ExpenseApproval) {
            return false;
        }

        if ($this->directorApprovals->allApproved($claim)) {
            return false;
        }

        return $this->directorApprovals->requiredCount($claim) > $this->directorApprovals->approvedCount($claim);
    }

    /**
     * @return array<string, mixed>
     */
    public function describe(ExpenseClaim $claim, bool $persistSnapshot = false): array
    {
        $claim->loadMissing(['center', 'approvals']);
        if ($persistSnapshot) {
            $this->directorApprovals->repairSnapshotFromCenter($claim);
            $claim->refresh();
        }

        $participants = $this->directorApprovals->directorParticipants($claim);
        $requiredNames = collect($participants)->pluck('name')->values()->all();
        $approvedNames = collect($participants)
            ->filter(fn (array $row): bool => $row['status'] === 'approved')
            ->pluck('name')
            ->values()
            ->all();

        return [
            'id' => (int) $claim->id,
            'claim_number' => $claim->claim_number,
            'center_name' => $claim->center?->name ?? '—',
            'amount' => (string) $claim->total_amount,
            'status' => $claim->status->value,
            'payment_status' => $claim->payment_status->value,
            'required_directors' => $requiredNames,
            'approved_directors' => $approvedNames,
            'pending_directors' => $this->directorApprovals->pendingDirectorNames($claim),
            'required_count' => $this->directorApprovals->requiredCount($claim),
            'approved_count' => $this->directorApprovals->approvedCount($claim),
            'progress' => $this->directorApprovals->progressLabel($claim),
            'proposed_status' => $claim->status === ExpenseClaimStatus::Approved
                ? ExpenseClaimStatus::PendingDirector->value
                : $claim->status->value,
            'action' => $claim->status === ExpenseClaimStatus::Approved
                ? 'reopen_pending_director'
                : 'refresh_snapshot',
        ];
    }

    public function apply(ExpenseClaim $claim): ExpenseClaim
    {
        if (! $this->isAffected($claim)) {
            return $claim;
        }

        $this->directorApprovals->repairSnapshotFromCenter($claim);
        $claim->refresh();

        if ($claim->status === ExpenseClaimStatus::Approved
            && $claim->payment_status === ExpensePaymentStatus::Unpaid
            && ! $this->directorApprovals->allApproved($claim)) {
            $claim->update([
                'status' => ExpenseClaimStatus::PendingDirector,
                'current_level' => 3,
                'blocked_level' => null,
                'designated_approver_id' => null,
                'final_approved_at' => null,
            ]);
            $claim = $claim->fresh();
            $pool = $this->directorApprovals->pendingDirectors($claim);
            if ($pool->isNotEmpty()) {
                $this->notifier->notifyUsers(
                    $pool,
                    $claim,
                    'expense_pending_level_3',
                    'Expense awaiting director approval',
                    $claim->claimNumber().' still needs director approval.',
                    '/director/expenses/'.$claim->id,
                );
            }
        }

        return $claim->fresh($this->claims->relations());
    }
}