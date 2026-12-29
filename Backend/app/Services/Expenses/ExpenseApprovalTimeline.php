<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\User;
use DateTimeInterface;

/**
 * Read-only approval timeline built from the claim, its approval rows, and the current approver pool.
 * It does not route, approve, reject, or record payment.
 */
final class ExpenseApprovalTimeline
{
    public function __construct(
        private readonly ExpenseApproverResolver $approvers,
        private readonly ExpenseDirectorApprovals $directorApprovals,
    ) {}

    /**
     * @return array{visible: bool, pending_text: ?string, stages: list<array<string, mixed>>}
     */
    public function forClaim(ExpenseClaim $claim): array
    {
        $claim->loadMissing(['employee', 'createdBy', 'approvals', 'payment.paidBy', 'center', 'vendor', 'walletTransaction.approvedBy']);

        if ($claim->status === ExpenseClaimStatus::Draft) {
            return [
                'visible' => false,
                'pending_text' => null,
                'stages' => [],
            ];
        }

        $decisions = [];
        foreach ($claim->approvals as $approval) {
            $decisions[(int) $approval->level] = $approval;
        }

        $pendingLevel = $this->pendingLevel($claim);
        $stages = [$this->createdStage($claim)];

        if ($claim->createdBy?->isCenterManager() !== true) {
            $stages[] = $this->approvalStage(
                $claim,
                1,
                'center_manager',
                'Center Manager Approval',
                'Center Manager',
                $decisions[1] ?? null,
                $pendingLevel,
            );
        }

        $stages[] = $this->approvalStage(
            $claim,
            2,
            'center_coordinator',
            'Center Coordinator Approval',
            'Center Coordinator',
            $decisions[2] ?? null,
            $pendingLevel,
        );
        $legacy = $this->legacyCombinedFinal($claim, $decisions);
        if ($legacy instanceof ExpenseApproval) {
            $role = filled($legacy->role) ? $legacy->role : 'Approver';
            $stages[] = $this->approvalStage(
                $claim,
                3,
                'final',
                $role.' Final Approval',
                $role,
                $legacy,
                null,
            );
        } else {
            $stages[] = $this->directorStage($claim, $pendingLevel);
            if (isset($decisions[4]) || $claim->status === ExpenseClaimStatus::PendingFinal) {
                $stages[] = $this->approvalStage(
                    $claim,
                    4,
                    'admin',
                    'Admin Final Approval',
                    'Admin',
                    $decisions[4] ?? null,
                    $pendingLevel,
                );
            }
        }
        $stages[] = $this->paymentStage($claim);
        $financeRejection = $this->financeRejectionStage($claim, $decisions[5] ?? null);
        if ($financeRejection !== null) {
            $stages[] = $financeRejection;
        }
        foreach ($this->adjustmentStages($claim) as $stage) {
            $stages[] = $stage;
        }

        return [
            'visible' => true,
            'pending_text' => $this->pendingText($stages),
            'stages' => $stages,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $stages
     */
    private function pendingText(array $stages): ?string
    {
        foreach ($stages as $stage) {
            if ($stage['status'] !== 'pending' || $stage['key'] === 'payment') {
                continue;
            }

            $names = $stage['pending_names'];
            if ($names === []) {
                return $stage['title'].' — no approver is assigned';
            }

            return $stage['title'].' — waiting on '.implode(', ', $names);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function createdStage(ExpenseClaim $claim): array
    {
        $employee = $claim->employee;
        $role = $this->claimantDesignation($claim);
        $name = $employee?->full_name ?: $claim->createdBy?->name;
        $stamp = $this->stamp($claim->submitted_at);

        return $this->node(
            'created',
            'Request Created',
            filled($name) ? $name : null,
            filled($role) ? $role : null,
            $stamp['date'],
            $stamp['time'],
            $stamp['acted_at'],
            'completed',
            'Submitted',
            'green',
            null,
            [],
            null,
        );
    }

    private function claimantDesignation(ExpenseClaim $claim): ?string
    {
        $written = trim((string) ($claim->employee?->designation ?? ''));
        if ($written !== '') {
            return $written;
        }

        $staff = trim((string) ($claim->employee?->staff_role ?? ''));
        if ($staff !== '') {
            return $claim->employee?->staffRoleEnum()->label();
        }

        $role = $claim->createdBy?->roleEnum()->label();

        return filled($role) ? $role : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function approvalStage(
        ExpenseClaim $claim,
        int $level,
        string $key,
        string $title,
        string $stageRole,
        ?ExpenseApproval $decision,
        ?int $pendingLevel,
    ): array {
        if ($decision instanceof ExpenseApproval) {
            $rejected = $decision->action === 'rejected';
            $stamp = $this->stamp($decision->created_at);

            return $this->node(
                $key,
                $title,
                filled($decision->approver_name) ? $decision->approver_name : null,
                filled($decision->role) ? $decision->role : null,
                $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                $rejected ? 'rejected' : 'completed',
                $rejected ? 'Rejected' : 'Approved',
                $rejected ? 'red' : 'green',
                filled($decision->remarks) ? $decision->remarks : null,
                [],
                null,
            );
        }

        if ($pendingLevel === $level) {
            $names = $this->pendingNames($claim, $level);

            return $this->node(
                $key,
                $title,
                $names === [] ? null : implode(', ', $names),
                $stageRole,
                null,
                null,
                null,
                'pending',
                'Pending',
                'orange',
                null,
                $names,
                $names === [] ? 'No approver is assigned' : null,
            );
        }

        return $this->node(
            $key,
            $title,
            null,
            $stageRole,
            null,
            null,
            null,
            'not_started',
            'Not Started',
            'grey',
            null,
            [],
            null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function adjustmentStages(ExpenseClaim $claim): array
    {
        $viewer = request()->user();
        if (! $viewer instanceof User || ! app(ExpenseInterestAccess::class)->canView($viewer)) {
            return [];
        }
        $statement = app(ExpenseInterestCalculator::class)->statement($claim);
        $stages = [];
        $remaining = $statement['original_paid_amount'];
        foreach ($statement['adjustments'] as $line) {
            if (($line['reversed_on'] ?? null) !== null) {
                continue;
            }
            $remaining = \App\Support\Money::sub($remaining, $line['amount']);
            $closed = \App\Support\Money::compare($remaining, '0.00') <= 0;
            $stamp = $this->stamp(\Illuminate\Support\Carbon::parse($line['effective_date'], \App\Support\AttendanceCalendar::TIMEZONE));
            $stages[] = $this->node(
                'income_adjustment_'.$line['id'],
                $closed ? 'Interest Closed' : 'Partial Interest Closure',
                $line['finance_user'],
                'Finance Team',
                $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                'completed',
                $closed ? 'Interest Closed' : 'Partially Closed',
                'green',
                'Income receipt '.($line['income_reference'] ?: ($line['adjustment_reference'] ?? '')),
                [],
                'Adjusted '.$line['amount'].' on '.$line['effective_date'].'. Remaining active principal '.$remaining.'.',
            );
        }

        return $stages;
    }

    private function paymentStage(ExpenseClaim $claim): array
    {
        $method = $claim->verifiedPaymentMethod();
        $hasPayment = $claim->payment !== null;
        $hasDebit = $claim->walletTransaction !== null || $claim->wallet_transaction_id !== null;

        if ($method === 'wallet' || ($claim->payment_status === ExpensePaymentStatus::SettledViaWallet && $hasDebit && ! $hasPayment)) {
            $stamp = $this->stamp($claim->wallet_settled_at ?? $claim->walletTransaction?->created_at);
            $transaction = $claim->walletTransaction;
            $settler = $transaction?->approvedBy;
            $remarks = filled($transaction?->remarks) ? (string) $transaction->remarks : null;
            $detail = 'Settlement amount '.number_format((float) $claim->total_amount, 2, '.', '');
            if (filled($claim->center?->name)) {
                $detail .= ' · '.$claim->center->name;
            }
            if (filled($transaction?->transaction_number)) {
                $detail .= ' · '.$transaction->transaction_number;
            }

            return $this->node(
                'payment',
                'Settled with Center Wallet',
                filled($settler?->name) ? $settler->name : null,
                $settler !== null ? $settler->roleEnum()->label() : 'Finance Team',
                $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                'completed',
                'Paid',
                'green',
                $remarks,
                [],
                $detail,
            );
        }

        $payment = $claim->payment;
        if ($method === 'vendor_payment' && $payment !== null) {
            $stamp = $this->stamp($payment->paid_at ?? $payment->created_at);
            $paidOn = $payment->paid_on;
            $payer = $payment->paidBy;
            $vendor = filled($claim->vendor?->name) ? $claim->vendor->name : ($claim->employee?->full_name ?: $claim->createdBy?->name);
            $detail = 'Payment amount '.number_format((float) $payment->amount, 2, '.', '');
            if (filled($vendor)) {
                $detail .= ' · '.$vendor;
            }
            if (filled($payment->payment_mode)) {
                $detail .= ' · '.str_replace('_', ' ', (string) $payment->payment_mode);
            }
            if (filled($payment->reference_number)) {
                $detail .= ' · '.$payment->reference_number;
            }
            if (filled($payment->attachment_path)) {
                $detail .= ' · Payment proof attached';
            }

            return $this->node(
                'payment',
                'Direct Paid to Vendor',
                filled($payment->paid_by_name) ? $payment->paid_by_name : null,
                $payer !== null ? $payer->roleEnum()->label() : 'Finance Team',
                $paidOn?->format('d M Y') ?? $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                'completed',
                'Paid',
                'green',
                filled($payment->remarks) ? $payment->remarks : null,
                [],
                $detail,
            );
        }

        if (($claim->payment_status === ExpensePaymentStatus::Paid || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet)
            && $method === null) {
            return $this->node(
                'payment',
                'Payment',
                null,
                null,
                null,
                null,
                null,
                'completed',
                'Review required',
                'orange',
                null,
                [],
                'Actual payment method could not be verified from payment or ledger records.',
            );
        }

        if (($claim->status === ExpenseClaimStatus::Approved || $claim->status === ExpenseClaimStatus::PendingFinal)
            && $claim->payment_status === ExpensePaymentStatus::Unpaid) {
            return $this->node(
                'payment',
                'Payment',
                null,
                null,
                null,
                null,
                null,
                'pending',
                'Pending',
                'orange',
                null,
                [],
                null,
            );
        }

        return $this->node(
            'payment',
            'Payment',
            null,
            null,
            null,
            null,
            null,
            'not_started',
            'Not Started',
            'grey',
            null,
            [],
            null,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function financeRejectionStage(ExpenseClaim $claim, mixed $decision): ?array
    {
        if (! $decision instanceof ExpenseApproval || $decision->action !== 'rejected') {
            return null;
        }

        $stamp = $this->stamp($decision->created_at);

        return $this->node(
            'finance_rejection',
            'Rejected by Finance',
            filled($decision->approver_name) ? $decision->approver_name : null,
            filled($decision->role) ? $decision->role : 'Finance Team',
            $stamp['date'],
            $stamp['time'],
            $stamp['acted_at'],
            'rejected',
            'Rejected',
            'red',
            filled($decision->remarks) ? $decision->remarks : $claim->rejection_remarks,
            [],
            null,
        );
    }

    /**
     * A finished claim whose only final row is the old combined Admin/Director
     * decision. New claims record the director at level 3 and the admin at level 4.
     *
     * @param  array<int, ExpenseApproval>  $decisions
     */
    private function legacyCombinedFinal(ExpenseClaim $claim, array $decisions): ?ExpenseApproval
    {
        $level3 = $decisions[3] ?? null;
        if (! $level3 instanceof ExpenseApproval || isset($decisions[4])) {
            return null;
        }

        if ($claim->status === ExpenseClaimStatus::Approved || $claim->payment_status === ExpensePaymentStatus::Paid) {
            $role = strtolower((string) $level3->role);
            if (str_contains($role, 'director')) {
                return null;
            }

            return $level3;
        }

        $role = strtolower((string) $level3->role);
        if ($claim->status === ExpenseClaimStatus::Rejected && str_contains($role, 'admin') && ! str_contains($role, 'director')) {
            return $level3;
        }

        return null;
    }

    private function pendingLevel(ExpenseClaim $claim): ?int
    {
        return $claim->pendingApprovalLevel();
    }

    /**
     * @return array<string, mixed>
     */
    private function directorStage(ExpenseClaim $claim, ?int $pendingLevel): array
    {
        $participants = array_map(
            fn (array $row): array => [
                'user_id' => $row['user_id'],
                'name' => $row['name'],
                'status' => $row['status'],
                'status_label' => $row['status_label'],
                'color' => $row['color'],
                'acted_at' => $row['acted_at'],
                'date' => $row['date'],
                'time' => $row['time'],
                'remarks' => $row['remarks'],
            ],
            $this->directorApprovals->directorParticipants($claim),
        );

        $progress = $this->directorApprovals->progressLabel($claim);
        $rejection = $this->directorApprovals->rejection($claim);
        $title = 'Director Approval — '.$progress;
        $pendingNames = $this->directorApprovals->pendingDirectorNames($claim);
        $remaining = count($pendingNames);

        if ($rejection instanceof ExpenseApproval) {
            $stamp = $this->stamp($rejection->created_at);

            return $this->node(
                'director',
                $title,
                $rejection->approver_name,
                $rejection->role,
                $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                'rejected',
                'Rejected',
                'red',
                filled($rejection->remarks) ? $rejection->remarks : null,
                $pendingNames,
                $remaining > 0 ? $remaining.' director approval(s) were not required after rejection.' : null,
                $participants,
            );
        }

        if ($this->directorApprovals->allApproved($claim)) {
            $last = $claim->approvals
                ->filter(fn (ExpenseApproval $row): bool => (int) $row->level === 3 && $row->action === 'approved')
                ->sortByDesc('id')
                ->first();
            $stamp = $this->stamp($last?->created_at);

            return $this->node(
                'director',
                $title,
                null,
                'Director',
                $stamp['date'],
                $stamp['time'],
                $stamp['acted_at'],
                'completed',
                'Approved',
                'green',
                null,
                [],
                'All required directors approved.',
                $participants,
            );
        }

        if ($pendingLevel === 3 || $claim->status === ExpenseClaimStatus::PendingDirector) {
            $detail = $remaining > 0
                ? 'Waiting for '.$remaining.' more director approval'.($remaining === 1 ? '' : 's').'.'
                : null;

            return $this->node(
                'director',
                $title,
                null,
                'Director',
                null,
                null,
                null,
                'pending',
                $this->directorApprovals->approvedCount($claim) > 0 ? 'Partially Approved' : 'Pending',
                'orange',
                null,
                $pendingNames,
                $detail,
                $participants,
            );
        }

        return $this->node(
            'director',
            $title,
            null,
            'Director',
            null,
            null,
            null,
            'not_started',
            'Not Started',
            'grey',
            null,
            [],
            null,
            $participants,
        );
    }

    /**
     * @return list<string>
     */
    private function pendingNames(ExpenseClaim $claim, int $level): array
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        $claimantId = (int) $claim->created_by_user_id;
        $pool = match ($level) {
            1 => $center === null ? collect() : $this->approvers->managers($center, $claimantId),
            2 => $center === null ? collect() : $this->approvers->coordinators($center, $claimantId),
            3 => $center === null ? collect() : $this->approvers->directors($center, $claimantId),
            4 => $this->approvers->admins($claimantId),
            default => collect(),
        };

        return $pool
            ->map(fn (User $user): string => $user->name)
            ->values()
            ->all();
    }

    /**
     * @return array{date: ?string, time: ?string, acted_at: ?string}
     */
    private function stamp(?DateTimeInterface $at): array
    {
        if ($at === null) {
            return ['date' => null, 'time' => null, 'acted_at' => null];
        }

        return [
            'date' => $at->format('d M Y'),
            'time' => $at->format('h:i A'),
            'acted_at' => $at->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @param  list<string>  $pendingNames
     * @return array<string, mixed>
     */
    private function node(
        string $key,
        string $title,
        ?string $personName,
        ?string $role,
        ?string $date,
        ?string $time,
        ?string $actedAt,
        string $status,
        string $statusLabel,
        string $color,
        ?string $remarks,
        array $pendingNames,
        ?string $detail,
        array $participants = [],
    ): array {
        return [
            'key' => $key,
            'title' => $title,
            'person_name' => $personName,
            'role' => $role,
            'date' => $date,
            'time' => $time,
            'acted_at' => $actedAt,
            'status' => $status,
            'status_label' => $statusLabel,
            'color' => $color,
            'remarks' => $remarks,
            'pending_names' => $pendingNames,
            'detail' => $detail,
            'participants' => $participants,
        ];
    }
}
