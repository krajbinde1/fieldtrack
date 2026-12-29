<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Support\Collection;

/**
 * Read-only audit of expense payment routing. It never writes, reverses, or deletes financial records.
 */
final class ExpensePaymentReconciliation
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly ExpenseDirectorApprovals $directorApprovals,
        private readonly ExpenseApprovalTimeline $timeline,
    ) {}

    /**
     * @return array{
     *     pending_eligible: int,
     *     paid_reviewed: int,
     *     findings: list<array<string, mixed>>,
     *     pending: list<array<string, mixed>>
     * }
     */
    public function report(?User $actor = null): array
    {
        $centerIds = $actor instanceof User ? $this->access->visibleCenterIds($actor) : null;
        $claims = ExpenseClaim::query()
            ->with(['payment', 'walletTransaction', 'approvals', 'center'])
            ->when(is_array($centerIds), fn ($query) => $query->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds))
            ->where('status', '!=', ExpenseClaimStatus::Draft->value)
            ->orderBy('id')
            ->get();

        $pending = [];
        $findings = [];
        $paidReviewed = 0;

        foreach ($claims as $claim) {
            if ($this->isEligiblePending($claim)) {
                $pending[] = $this->pendingRow($claim);
                foreach ($this->pendingIssues($claim) as $issue) {
                    $findings[] = $this->finding($claim, $issue, null);
                }
            }

            if (in_array($claim->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true)) {
                $paidReviewed++;
                $verified = $claim->verifiedPaymentMethod();
                foreach ($this->paidIssues($claim, $verified) as $issue) {
                    $findings[] = $this->finding($claim, $issue, $verified);
                }
            }
        }

        return [
            'pending_eligible' => count($pending),
            'paid_reviewed' => $paidReviewed,
            'findings' => $findings,
            'pending' => $pending,
        ];
    }

    private function isEligiblePending(ExpenseClaim $claim): bool
    {
        return $claim->status !== ExpenseClaimStatus::Rejected
            && $claim->payment_status === ExpensePaymentStatus::Unpaid
            && $this->directorApprovals->paymentReady($claim)
            && ! $claim->approvals->contains(fn ($approval): bool => $approval->action === 'rejected')
            && (
                $claim->status === ExpenseClaimStatus::Approved
                || $claim->status === ExpenseClaimStatus::PendingFinal
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function pendingRow(ExpenseClaim $claim): array
    {
        return [
            'id' => $claim->id,
            'claim_number' => $claim->claim_number,
            'center' => $claim->center?->name,
            'amount' => number_format((float) $claim->total_amount, 2, '.', ''),
            'suggested_payment_type' => $claim->payment_type?->value,
            'status' => $claim->status?->value,
            'payment_status' => $claim->payment_status?->value,
            'approval_count' => $claim->approvals->where('action', 'approved')->count(),
        ];
    }

    /**
     * @return list<string>
     */
    private function pendingIssues(ExpenseClaim $claim): array
    {
        $issues = [];
        if ($claim->payment !== null) {
            $issues[] = 'pending_with_payment_record';
        }
        if ($claim->wallet_transaction_id !== null || CenterWalletTransaction::query()->where('expense_id', $claim->id)->exists()) {
            $issues[] = 'pending_with_wallet_debit';
        }
        $stage = collect($this->timeline->forClaim($claim)['stages'] ?? [])->firstWhere('key', 'payment');
        if (($stage['title'] ?? null) !== 'Payment' || ($stage['status_label'] ?? null) !== 'Pending') {
            $issues[] = 'incorrect_pending_timeline_label';
        }

        return $issues;
    }

    /**
     * @return list<string>
     */
    private function paidIssues(ExpenseClaim $claim, ?string $verified): array
    {
        $issues = [];
        $hasPayment = $claim->payment instanceof ExpensePayment;
        $debitCount = CenterWalletTransaction::query()->where('expense_id', $claim->id)->count();

        if ($hasPayment && $debitCount > 0) {
            $issues[] = 'duplicate_payment_and_wallet_debit';
        }
        if ($debitCount > 1) {
            $issues[] = 'duplicate_wallet_debit';
        }
        if ($claim->payment_status === ExpensePaymentStatus::Paid && ! $hasPayment) {
            $issues[] = 'paid_without_payment_record';
        }
        if ($claim->payment_status === ExpensePaymentStatus::SettledViaWallet && $debitCount === 0) {
            $issues[] = 'wallet_status_without_ledger';
        }
        if ($hasPayment && $claim->payment_type?->value === 'wallet') {
            $issues[] = 'legacy_payment_type_inconsistency';
        }
        if ($debitCount > 0 && $claim->payment_type?->value === 'vendor_payment' && ! $hasPayment) {
            $issues[] = 'legacy_payment_type_inconsistency';
        }
        if ($verified === null) {
            $issues[] = 'actual_method_unverified';
        }

        $stage = collect($this->timeline->forClaim($claim)['stages'] ?? [])->firstWhere('key', 'payment');
        $expectedTitle = match ($verified) {
            'vendor_payment' => 'Direct Paid to Vendor',
            'wallet' => 'Settled with Center Wallet',
            default => 'Payment',
        };
        if (($stage['title'] ?? null) !== $expectedTitle) {
            $issues[] = 'incorrect_paid_timeline_label';
        }

        return array_values(array_unique($issues));
    }

    /**
     * @return array<string, mixed>
     */
    private function finding(ExpenseClaim $claim, string $issue, ?string $verified): array
    {
        return [
            'claim_number' => $claim->claim_number,
            'center' => $claim->center?->name,
            'payment_status' => $claim->payment_status?->value,
            'stored_payment_type' => $claim->payment_type?->value,
            'verified_method' => $verified,
            'issue' => $issue,
        ];
    }
}
