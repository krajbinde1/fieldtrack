<?php

namespace App\Services\Expenses;

use App\Enums\CenterExpenseCategory;
use App\Enums\CenterStaffRole;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Services\Vendors\VendorService;
use App\Enums\ExpenseType;
use App\Enums\UserRole;
use App\Models\Center;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpenseClaimEdit;
use App\Models\ExpenseItem;
use App\Models\ExpenseItemAttachment;
use App\Models\ExpensePayment;
use App\Models\AppNotification;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseReceiptUpload;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Notifications\ExpensePushNotifier;
use App\Services\OrganizationAccessService;
use App\Services\Budget\CenterBudgetReservationService;
use App\Services\Wallets\WalletService;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ExpenseClaimService
{
    /** @var list<array{0: string, 1: string}> */
    private array $retiredFiles = [];

    public function __construct(
        private readonly ExpenseApproverResolver $approvers,
        private readonly ExpensePushNotifier $notifier,
        private readonly OrganizationAccessService $access,
        private readonly AdminCenterContext $centers,
        private readonly SelfTravelService $selfTravel,
        private readonly ExpenseApprovalTimeline $timeline,
        private readonly ExpenseDirectorApprovals $directorApprovals,
        private readonly WalletService $wallets,
        private readonly CenterBudgetReservationService $budgets,
        private readonly \App\Services\Auth\MultipleAccountService $multipleAccounts,
        private readonly \App\Services\Notifications\ExpensePaymentCompletionNotifier $paymentCompletion,
    ) {}

    /**
     * @return list<string>
     */
    public function relations(): array
    {
        return [
            'employee',
            'center',
            'scheme',
            'createdBy',
            'designatedApprover',
            'items.attachments',
            'edits.user',
            'approvals.user',
            'payment.paidBy',
            'walletTransaction.approvedBy',
            'vendor',
            'employee.bankDetails',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, UploadedFile|null>  $receipts
     */
    public function save(
        User $user,
        array $items,
        array $receipts,
        bool $submit,
        ?ExpenseClaim $claim = null,
        ?int $centerId = null,
        ?string $paymentType = null,
        ?string $expenseClassification = null,
        ?int $vendorId = null,
    ): ExpenseClaim {
        abort_unless(
            $user->isEmployeeUser() || $user->isCenterManager(),
            403,
            'This account cannot submit expenses.',
        );

        $editing = $claim instanceof ExpenseClaim;
        if ($editing) {
            $claim->loadMissing('center');
            $center = $claim->center;
            if (! $center instanceof Center) {
                throw ValidationException::withMessages([
                    'center' => 'This expense is not assigned to a center.',
                ]);
            }
        } else {
            $center = $this->submissionCenter($user, $centerId);
        }
        $employeeId = $this->submissionEmployeeId($user, $center);

        $this->retiredFiles = [];

        try {
            $saved = DB::transaction(function () use ($user, $employeeId, $center, $items, $receipts, $submit, $claim, $paymentType, $expenseClassification, $vendorId, $editing): ExpenseClaim {
            if ($editing) {
                $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
                $this->assertOwner($user, $claim);
                $this->assertOwnerCanEdit($claim);
            } else {
                $claim = ExpenseClaim::query()->create([
                    'employee_id' => $employeeId,
                    'center_id' => $center->id,
                    'scheme_id' => $center->scheme_id,
                    'created_by_user_id' => $user->id,
                    'claim_number' => 'EXP-TMP-'.(string) str()->uuid(),
                    'status' => ExpenseClaimStatus::Draft,
                    'payment_status' => ExpensePaymentStatus::Unpaid,
                    'current_level' => 0,
                    'total_amount' => 0,
                ]);
                $claim->update([
                    'claim_number' => sprintf('EXP-%s-%04d', AttendanceCalendar::today()->format('Y'), $claim->id),
                ]);
            }

            $this->replaceItems($claim, $user, $items, $receipts, $submit, $paymentType, $expenseClassification);
            $claim->update([
                'total_amount' => $claim->items()->sum('amount'),
            ]);
            if ($user->isCenterManager() && $paymentType === ExpensePaymentType::Reimbursement->value) {
                throw ValidationException::withMessages([
                    'payment_type' => 'Use Center Wallet / Petty Cash or Vendor Payment for new center expenses.',
                ]);
            }
            $this->applyPaymentType($claim, $paymentType);
            $this->applyClassificationAndVendor(
                $user,
                $claim,
                $center,
                $expenseClassification,
                $vendorId,
                $editing,
            );
            $claim->refresh();
            $this->budgets->assertCanSpend($claim);
            if ($editing) {
                $this->budgets->recalculate($claim);
            }
            if ($editing) {
                $claim->increment('content_revision');
                ExpenseClaimEdit::query()->create([
                    'expense_claim_id' => $claim->id,
                    'user_id' => $user->id,
                    'changes' => [
                        'total_amount' => number_format((float) $claim->fresh()->total_amount, 2, '.', ''),
                        'payment_type' => $claim->fresh()->payment_type?->value,
                        'item_count' => $claim->items()->count(),
                        'attachment_count' => ExpenseItemAttachment::query()->whereIn('expense_item_id', $claim->items()->pluck('id'))->count(),
                    ],
                ]);
                $claim->touch();
            }

            if ($submit && $claim->status === ExpenseClaimStatus::Draft) {
                $this->submitLocked($user, $claim->fresh());
            }

            return $claim->fresh($this->relations());
            });
        } catch (\Throwable $exception) {
            $this->retiredFiles = [];
            throw $exception;
        }

        foreach ($this->retiredFiles as [$disk, $path]) {
            Storage::disk($disk)->delete($path);
        }
        $this->retiredFiles = [];

        return $saved;
    }

    public function submit(User $user, ExpenseClaim $claim): ExpenseClaim
    {
        return DB::transaction(function () use ($user, $claim): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $this->assertOwner($user, $claim);
            $this->submitLocked($user, $claim);

            return $claim->fresh($this->relations());
        });
    }

    public function approve(User $user, ExpenseClaim $claim, ?string $remarks, bool $confirmWalletPayment = false, ?int $expectedRevision = null): ExpenseClaim
    {
        return DB::transaction(function () use ($user, $claim, $remarks, $confirmWalletPayment, $expectedRevision): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $revision = (int) $claim->content_revision;
            if ($revision > 0 && $expectedRevision !== $revision) {
                throw ValidationException::withMessages([
                    'content_revision' => 'Reload the latest expense details before approval.',
                ]);
            }
            $level = $this->assertCanDecide($user, $claim);
            if ($claim->usesCenterWallet() && $level === 1 && ! $confirmWalletPayment) {
                throw ValidationException::withMessages([
                    'confirm_wallet_payment' => 'Confirm that this expense was paid from the center petty cash wallet.',
                ]);
            }
            $this->recordDecision($claim, $user, $level, 'approved', $remarks);
            $this->dismissPendingLevelNotifications($claim, $level);

            if ($level === 1) {
                $this->alignCenterToActingManager($user, $claim);
                if ($claim->usesCenterWallet()) {
                    $claim->update([
                        'wallet_confirmed_by' => $user->id,
                        'wallet_confirmed_at' => now(),
                    ]);
                }
            }

            if ($level === 3) {
                $this->directorApprovals->ensureSnapshot($claim);
                $this->dismissDirectorPendingNotification($user, $claim);
                if (! $this->directorApprovals->allApproved($claim)) {
                    return $claim->fresh($this->relations());
                }

                return $this->completeAfterDirectors($claim);
            }

            if ($level >= 4) {
                $claim->update([
                    'status' => ExpenseClaimStatus::Approved,
                    'payment_status' => ExpensePaymentStatus::Unpaid,
                    'current_level' => $level,
                    'blocked_level' => null,
                    'designated_approver_id' => null,
                    'final_approved_at' => now(),
                ]);
                $fresh = $claim->fresh();
                $this->notifyPaymentTeam($fresh);
                $this->tellMobilizer(
                    $fresh,
                    'expense_approved',
                    'Expense approved',
                    'Your expense '.$fresh->claimNumber().' is approved and pending payment.',
                );

                return $claim->fresh($this->relations());
            }

            $this->routeToLevel($claim, $level + 1);

            return $claim->fresh($this->relations());
        });
    }

    public function reject(User $user, ExpenseClaim $claim, string $remarks): ExpenseClaim
    {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw ValidationException::withMessages([
                'remarks' => 'Rejection remarks are required.',
            ]);
        }

        return DB::transaction(function () use ($user, $claim, $remarks): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $level = $this->assertCanDecide($user, $claim);
            $this->recordDecision($claim, $user, $level, 'rejected', $remarks);
            $this->dismissPendingLevelNotifications($claim, $level);
            if ($level === 3) {
                $this->dismissAllDirectorPendingNotifications($claim);
            }
            $claim->update([
                'status' => ExpenseClaimStatus::Rejected,
                'blocked_level' => null,
                'designated_approver_id' => null,
                'rejected_at' => now(),
                'rejection_remarks' => $remarks,
            ]);
            $this->selfTravel->release($claim);
            $this->budgets->release($claim);
            $fresh = $claim->fresh();
            $walletNote = $fresh->usesCenterWallet()
                ? ' The center wallet balance was not changed.'
                : '';
            $this->tellMobilizer(
                $fresh,
                'expense_rejected',
                'Expense rejected',
                'Your expense '.$fresh->claimNumber()." was rejected.{$walletNote}\nRemarks: {$remarks}",
            );

            return $claim->fresh($this->relations());
        });
    }

    public function canRejectPendingPayment(User $user, ExpenseClaim $claim): bool
    {
        return $this->canRecordPayment($user, $claim);
    }

    public function rejectPendingPayment(User $user, ExpenseClaim $claim, string $remarks): ExpenseClaim
    {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw ValidationException::withMessages([
                'remarks' => 'Rejection remarks are required.',
            ]);
        }

        if (! $this->canExecutePayment($user)) {
            abort(403, 'Only Finance or Admin can reject a pending payment.');
        }

        if (! $this->centerIsVisible($user, (int) $claim->center_id)) {
            abort(403, 'This expense is outside your assigned centers.');
        }

        return DB::transaction(function () use ($user, $claim, $remarks): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if (! $this->centerIsVisible($user, (int) $claim->center_id)) {
                abort(403, 'This expense is outside your assigned centers.');
            }
            if ($claim->isFullyPaid()
                || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet
                || $claim->payment_status === ExpensePaymentStatus::Paid
                || $claim->payment()->exists()) {
                throw ValidationException::withMessages([
                    'payment' => 'A paid expense cannot be rejected.',
                ]);
            }
            if ($claim->status === ExpenseClaimStatus::Rejected
                || $claim->approvals()->where('action', 'rejected')->exists()) {
                throw ValidationException::withMessages([
                    'payment' => 'This expense has already been rejected.',
                ]);
            }
            if (! $this->canRejectPendingPayment($user, $claim->fresh($this->relations()))) {
                throw ValidationException::withMessages([
                    'payment' => 'Only a director-approved, unpaid claim can be rejected by Finance.',
                ]);
            }

            $this->recordDecision($claim, $user, 5, 'rejected', $remarks);
            $claim->update([
                'status' => ExpenseClaimStatus::Rejected,
                'blocked_level' => null,
                'designated_approver_id' => null,
                'rejected_at' => now(),
                'rejection_remarks' => $remarks,
            ]);
            $this->selfTravel->release($claim);
            $this->budgets->release($claim);
            $fresh = $claim->fresh($this->relations());
            $this->dismissPendingPaymentNotifications($fresh);
            $this->notifyFinanceRejection($fresh, $user, $remarks);

            return $fresh;
        });
    }

    /**
     * @param  array{amount: mixed, payment_mode: string, reference_number?: ?string, paid_on: string, remarks?: ?string}  $payload
     */
    public function markPaid(User $user, ExpenseClaim $claim, array $payload, ?UploadedFile $proof = null): ExpenseClaim
    {
        if (! $this->canExecutePayment($user)) {
            abort(403, 'Only Finance or Admin can record payment.');
        }

        if (! $this->centerIsVisible($user, (int) $claim->center_id)) {
            abort(403, 'This expense is outside your assigned centers.');
        }

        $paid = DB::transaction(function () use ($user, $claim, $payload, $proof): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if (! $this->centerIsVisible($user, (int) $claim->center_id)) {
                abort(403, 'This expense is outside your assigned centers.');
            }
            if ($claim->status === ExpenseClaimStatus::Rejected
                || $claim->approvals()->where('action', 'rejected')->exists()) {
                throw ValidationException::withMessages([
                    'payment' => 'A rejected expense cannot be paid or settled.',
                ]);
            }
            if ($claim->isFullyPaid()
                || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet
                || $claim->payment_status === ExpensePaymentStatus::Paid
                || $claim->payment()->exists()) {
                throw ValidationException::withMessages([
                    'payment' => 'This expense has already been paid.',
                ]);
            }
            $directorApproved = $this->directorApprovals->paymentReady($claim);
            $payable = $directorApproved
                && ! $claim->isFullyPaid()
                && $claim->payment_status === ExpensePaymentStatus::Unpaid
                && ! $claim->payment()->exists()
                && (
                    $claim->status === ExpenseClaimStatus::Approved
                    || $claim->status === ExpenseClaimStatus::PendingFinal
                );
            if (! $payable) {
                throw ValidationException::withMessages([
                    'payment' => 'Only a director-approved, unpaid claim can be marked paid.',
                ]);
            }
            if ($this->multipleAccounts->financeApprovedByLinkedDirector($user, (int) $claim->id)) {
                throw ValidationException::withMessages([
                    'payment' => 'The linked Finance account cannot pay an expense approved by the same Director account.',
                ]);
            }

            $method = $this->completionMethod($claim, $payload);
            if ($method === 'wallet') {
                return $this->completeWalletSettlement($user, $claim, $payload);
            }

            return $this->completeVendorPayment($user, $claim, $payload, $proof);
        });

        try {
            $this->dismissPendingPaymentNotifications($paid);
            $this->paymentCompletion->notify($user, $paid);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $paid;
    }

    public function canRecordPayment(User $user, ExpenseClaim $claim): bool
    {
        if (! $this->canExecutePayment($user) || ! $this->centerIsVisible($user, (int) $claim->center_id)) {
            return false;
        }

        if ($claim->status === ExpenseClaimStatus::Rejected
            || $claim->isFullyPaid()
            || $claim->payment_status !== ExpensePaymentStatus::Unpaid
            || $claim->payment()->exists()
            || $claim->approvals()->where('action', 'rejected')->exists()) {
            return false;
        }
        $directorApproved = $this->directorApprovals->paymentReady($claim);
        if ($this->multipleAccounts->financeApprovedByLinkedDirector($user, (int) $claim->id)) {
            return false;
        }

        return $directorApproved && (
            $claim->status === ExpenseClaimStatus::Approved
            || $claim->status === ExpenseClaimStatus::PendingFinal
        );
    }

    public function settlementAction(ExpenseClaim $claim): ?string
    {
        if ($claim->status === ExpenseClaimStatus::Rejected || $claim->payment_status !== ExpensePaymentStatus::Unpaid) {
            return null;
        }

        return 'complete';
    }

    public function canExecutePayment(User $user): bool
    {
        return $user->isFinanceTeam() || $user->isAdmin();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function completionMethod(ExpenseClaim $claim, array $payload): string
    {
        $raw = strtolower(trim((string) ($payload['completion_method'] ?? $payload['payment_completion'] ?? '')));
        if (in_array($raw, ['wallet', 'center_wallet', 'wallet_payment'], true)) {
            return 'wallet';
        }
        if (in_array($raw, ['vendor_payment', 'vendor', 'direct_vendor', 'direct_payment'], true)) {
            return 'vendor_payment';
        }
        if ($raw !== '') {
            throw ValidationException::withMessages([
                'completion_method' => 'Choose Direct Payment to Vendor or Settle with Center Wallet.',
            ]);
        }

        return $claim->usesCenterWallet() ? 'wallet' : 'vendor_payment';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function completeWalletSettlement(User $user, ExpenseClaim $claim, array $payload): ExpenseClaim
    {
        if (! filter_var($payload['confirm_settlement'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            throw ValidationException::withMessages([
                'confirm_settlement' => 'Confirm the center wallet settlement before continuing.',
            ]);
        }
        if ($claim->payment()->exists()) {
            throw ValidationException::withMessages([
                'payment' => 'This expense has already been paid.',
            ]);
        }

        $preview = $this->settlementWalletPreview($claim);
        if (($preview['sufficient'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'amount' => 'Insufficient center wallet balance to settle this expense.',
            ]);
        }

        $claim->update([
            'payment_type' => ExpensePaymentType::Wallet,
            'wallet_settlement_status' => 'pending',
        ]);
        $claim->refresh();

        $existing = $claim->wallet_transaction_id
            ? CenterWalletTransaction::query()->whereKey($claim->wallet_transaction_id)->lockForUpdate()->first()
            : CenterWalletTransaction::query()->where('expense_id', $claim->id)->lockForUpdate()->first();
        $transaction = $existing instanceof CenterWalletTransaction
            ? $existing
            : $this->wallets->settleExpense(
                $user,
                $claim,
                $this->nullableString($payload['remarks'] ?? null),
                isset($payload['paid_on']) ? (string) $payload['paid_on'] : null,
            );
        $paidOn = $this->nullableString($payload['paid_on'] ?? null) ?? AttendanceCalendar::today()->toDateString();
        app(ExpensePaidDateService::class)->assertPayableDate($paidOn);
        $claim->update([
            'status' => ExpenseClaimStatus::Approved,
            'payment_status' => ExpensePaymentStatus::SettledViaWallet,
            'payment_type' => ExpensePaymentType::Wallet,
            'final_approved_at' => $claim->final_approved_at ?? now(),
            'wallet_transaction_id' => $transaction->id,
            'wallet_settlement_status' => 'settled',
            'wallet_settled_at' => $claim->wallet_settled_at ?? now(),
        ]);
        app(ExpensePaidDateService::class)->verifyOnPayment($claim, $user, $paidOn);
        $this->budgets->utilize($claim->fresh(), $user, $paidOn);
        \App\Support\ExpensePaymentReference::assignToClaim($claim->fresh(['items', 'payment']));
        $this->auditLinkedFinancePayment($user, $claim);

        return $claim->fresh($this->relations());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function completeVendorPayment(User $user, ExpenseClaim $claim, array $payload, ?UploadedFile $proof): ExpenseClaim
    {
        if (CenterWalletTransaction::query()->where('expense_id', $claim->id)->exists()) {
            throw ValidationException::withMessages([
                'payment' => 'This expense already has a center wallet debit and cannot be paid to the vendor.',
            ]);
        }

        $amount = round((float) ($payload['amount'] ?? $claim->total_amount), 2);
        if ($amount <= 0 || abs($amount - (float) $claim->total_amount) > 0.009) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must match the approved claim total.',
            ]);
        }

        $mode = (string) ($payload['payment_mode'] ?? '');
        if (! in_array($mode, ['cash', 'upi', 'bank_transfer', 'cheque'], true)) {
            throw ValidationException::withMessages([
                'payment_mode' => 'Choose Bank Transfer, UPI, Cheque or Cash.',
            ]);
        }
        $reference = $this->nullableString($payload['reference_number'] ?? null);
        if (in_array($mode, ['upi', 'bank_transfer', 'cheque'], true) && $reference === null) {
            throw ValidationException::withMessages([
                'reference_number' => 'UTR / transaction reference is required for this payment mode.',
            ]);
        }
        if ($this->nullableString($payload['paid_on'] ?? null) === null) {
            throw ValidationException::withMessages([
                'paid_on' => 'Enter the payment date.',
            ]);
        }
        app(ExpensePaidDateService::class)->assertPayableDate((string) $payload['paid_on']);

        $stored = $this->storePaymentProof($proof, (int) $claim->id);

        try {
            ExpensePayment::query()->create([
                'expense_claim_id' => $claim->id,
                'center_id' => $claim->center_id,
                'amount' => $amount,
                'payment_mode' => $mode,
                'reference_number' => $reference,
                'paid_on' => $payload['paid_on'],
                'paid_at' => now(),
                'remarks' => $this->nullableString($payload['remarks'] ?? null),
                'paid_by_user_id' => $user->id,
                'paid_by_name' => $user->name,
                'attachment_disk' => $stored['disk'],
                'attachment_path' => $stored['path'],
                'attachment_name' => $stored['name'],
            ]);
        } catch (UniqueConstraintViolationException) {
            if ($stored['path'] !== null && $stored['disk'] !== null) {
                Storage::disk($stored['disk'])->delete($stored['path']);
            }
            throw ValidationException::withMessages([
                'payment' => 'This expense has already been paid.',
            ]);
        }
        $claim->update([
            'status' => ExpenseClaimStatus::Approved,
            'payment_status' => ExpensePaymentStatus::Paid,
            'payment_type' => ExpensePaymentType::VendorPayment,
            'wallet_settlement_status' => 'not_applicable',
            'final_approved_at' => $claim->final_approved_at ?? now(),
        ]);
        app(ExpensePaidDateService::class)->verifyOnPayment($claim, $user, (string) $payload['paid_on']);
        $this->budgets->utilize($claim->fresh(), $user, (string) $payload['paid_on']);
        $this->auditLinkedFinancePayment($user, $claim);

        return $claim->fresh($this->relations());
    }

    private function auditLinkedFinancePayment(User $user, ExpenseClaim $claim): void
    {
        $director = $this->multipleAccounts->linkedDirectorForFinance($user);
        if (! $director instanceof User) {
            return;
        }

        $this->multipleAccounts->audit('payment_recorded', $user, $director, $user, [
            'expense_claim_id' => $claim->id,
            'paid_by_user_id' => $user->id,
            'initiating_director_user_id' => $director->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function settlementWalletPreview(ExpenseClaim $claim): array
    {
        $preview = $this->wallets->expensePreview($claim);
        $already = ($preview['already_debited'] ?? false) === true;
        if ($already) {
            $preview['balance_after_settlement'] = $preview['current_balance'];
            $preview['expected_balance_after_approval'] = $preview['current_balance'];
            $preview['sufficient'] = true;
        }

        return $preview;
    }

    public function assertCanView(User $user, ExpenseClaim $claim): void
    {
        if ((int) $claim->created_by_user_id === (int) $user->id) {
            return;
        }

        if (! $this->claimIsVisible($user, $claim)) {
            abort(403, 'You cannot view this expense.');
        }

        if ($user->isFinanceTeam()) {
            if ($this->financeCanView($user, $claim)) {
                return;
            }

            abort(403, 'You cannot view this expense.');
        }

        if ($user->isAdminOrDirector() || $user->isCenterCoordinator() || $user->isCenterManager() || $user->isProjectHead()) {
            return;
        }

        abort(403, 'You cannot view this expense.');
    }

    /**
     * @return array{total_submitted: string, pending_approval: string, approved: string, paid: string}
     */
    public function summaryFor(User $user): array
    {
        $rows = ExpenseClaim::query()
            ->where('created_by_user_id', $user->id)
            ->where('status', '!=', ExpenseClaimStatus::Draft->value)
            ->get(['status', 'payment_status', 'total_amount', 'wallet_settlement_status', 'wallet_transaction_id']);

        $sum = function (callable $filter) use ($rows): string {
            return number_format((float) $rows->filter($filter)->sum(fn (ExpenseClaim $claim) => (float) $claim->total_amount), 2, '.', '');
        };

        return [
            'total_submitted' => $sum(fn (): bool => true),
            'pending_approval' => $sum(fn (ExpenseClaim $claim): bool => $claim->status->isPendingApproval()),
            'approved' => $sum(fn (ExpenseClaim $claim): bool => $claim->status === ExpenseClaimStatus::Approved && ! $claim->isFullyPaid()),
            'paid' => $sum(fn (ExpenseClaim $claim): bool => $claim->isFullyPaid()),
        ];
    }

    public function queueQuery(User $user): Builder
    {
        $query = $this->assignedCenterQuery($user);

        if ($user->isFinanceTeam()) {
            return $this->pendingPaymentQuery($user);
        }

        if ($user->isAdmin()) {
            return $this->pendingPaymentQuery($user);
        }

        if ($user->isDirector()) {
            return $this->wherePriorStagesApproved(
                $this->directorApprovals->applyDirectorPendingScope($query, $user),
                3,
            );
        }

        if ($user->isCenterCoordinator()) {
            return $this->whereWaitingAt($query, 2)
                ->where('created_by_user_id', '!=', $user->id);
        }

        if ($user->isCenterManager()) {
            return $this->whereWaitingAt(
                $this->applyVisibilityScope(ExpenseClaim::query(), $user),
                1,
            )->where('created_by_user_id', '!=', $user->id);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Live tab membership for the signed-in user. Each call queries the database.
     * Pending is only the claim waiting on this user. A paid or rejected claim is never pending or approved.
     */
    public function tabQuery(User $user, string $status): Builder
    {
        return match ($status) {
            'pending' => $this->queueQuery($user),
            'pending_payment' => $this->pendingPaymentQuery($user),
            'approved' => $this->approvedTabQuery($user),
            'rejected' => $this->rejectedTabQuery($user),
            'paid', 'payment' => $this->paidTabQuery($user),
            default => $this->historyTabQuery($user),
        };
    }

    /**
     * @return array{pending: int, approved: int, rejected: int, paid: int, history: int}
     */
    public function tabCounts(User $user): array
    {
        $counts = [];
        foreach (['pending', 'pending_payment', 'approved', 'rejected', 'paid', 'history'] as $status) {
            $counts[$status] = $this->tabQuery($user, $status)->count();
        }

        return $counts;
    }

    public function visibleQuery(User $user): Builder
    {
        $query = $this->assignedCenterQuery($user);
        $selected = $this->centers->idFor($user);
        if ($selected !== null) {
            $query->where('center_id', $selected);
        }

        return $query;
    }

    /**
     * Claims this user may see. The open center must not hide a claim that is
     * already waiting for the assigned Center Manager.
     */
    public function applyVisibilityScope(Builder $query, User $user): Builder
    {
        $centers = $this->expenseCenterIds($user);
        if ($centers === null) {
            return $query;
        }

        $ids = $centers === [] ? [-1] : $centers;
        if ($user->isFinanceTeam()) {
            return $this->financePaymentScope($query->whereIn('expense_claims.center_id', $ids));
        }

        if (! $user->isCenterManager()) {
            return $query->whereIn('expense_claims.center_id', $ids);
        }

        return $query->where(function (Builder $inner) use ($ids): void {
            $inner->whereIn('expense_claims.center_id', $ids)
                ->orWhereHas('employee', function (Builder $employee) use ($ids): void {
                    $employee->where(function (Builder $match) use ($ids): void {
                        $match->whereIn('employees.center_id', $ids)
                            ->orWhereHas('assignedCenters', fn (Builder $assigned): Builder => $assigned->whereIn('centers.id', $ids));
                    });
                });
        });
    }

    /**
     * Pivot assignments plus the center's primary Center Manager.
     * A selected center is not applied here.
     *
     * @return list<int>|null
     */
    private function expenseCenterIds(User $user): ?array
    {
        $ids = $this->access->visibleCenterIds($user);
        if ($ids === null || ! $user->isCenterManager() || $user->isCenterLogin()) {
            return $ids;
        }

        $primary = Center::query()
            ->where('primary_center_manager_id', $user->id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique(array_map(intval(...), array_merge($ids, $primary))));
    }

    /**
     * Assigned centers only. The open center must not hide a claim that is
     * already waiting for this approver.
     */
    private function constrainFullyPaid(Builder $query): Builder
    {
        return $query->where(function (Builder $inner): void {
            $inner->whereIn('payment_status', [
                ExpensePaymentStatus::Paid->value,
                ExpensePaymentStatus::SettledViaWallet->value,
            ])->orWhere('wallet_settlement_status', 'settled')
                ->orWhereNotNull('wallet_transaction_id')
                ->orWhereHas('payment', function (Builder $payment): void {
                    $payment->whereColumn('expense_payments.amount', '>=', 'expense_claims.total_amount');
                });
        })->where('status', '!=', ExpenseClaimStatus::Rejected->value);
    }

    private function constrainNotFullyPaid(Builder $query): Builder
    {
        return $query->whereNotIn('payment_status', [
            ExpensePaymentStatus::Paid->value,
            ExpensePaymentStatus::SettledViaWallet->value,
        ])->where(function (Builder $inner): void {
            $inner->whereNull('wallet_settlement_status')
                ->orWhere('wallet_settlement_status', '!=', 'settled');
        })->whereNull('wallet_transaction_id')
            ->whereDoesntHave('payment', function (Builder $payment): void {
                $payment->whereColumn('expense_payments.amount', '>=', 'expense_claims.total_amount');
            });
    }

    private function assignedCenterQuery(User $user): Builder
    {
        $query = ExpenseClaim::query();
        $centers = $this->access->visibleCenterIds($user);
        if (is_array($centers)) {
            $query->whereIn('center_id', $centers === [] ? [-1] : $centers);
        }

        return $query;
    }

    private function approvedTabQuery(User $user): Builder
    {
        return ExpenseClaim::query()
            ->where('status', '!=', ExpenseClaimStatus::Rejected->value)
            ->where(fn (Builder $query) => $this->constrainNotFullyPaid($query))
            ->whereHas('approvals', function (Builder $approvals) use ($user): void {
                $approvals->where('expense_approvals.user_id', $user->id)
                    ->where('action', 'approved');
            });
    }

    private function rejectedTabQuery(User $user): Builder
    {
        return ExpenseClaim::query()
            ->where('status', ExpenseClaimStatus::Rejected->value)
            ->where(function (Builder $inner) use ($user): void {
                $inner->whereIn(
                    'expense_claims.id',
                    $this->rejectedCenterQuery($user)->select('expense_claims.id'),
                )->orWhereHas('approvals', function (Builder $approvals) use ($user): void {
                    $approvals->where('expense_approvals.user_id', $user->id);
                });
            });
    }

    private function paidTabQuery(User $user): Builder
    {
        $paid = $this->constrainFullyPaid(ExpenseClaim::query());

        if ($user->isFinanceTeam()) {
            return $this->applyVisibilityScope($paid, $user);
        }

        if ($user->isAdmin() || $user->isDirector()) {
            return $this->applyVisibilityScope($paid, $user);
        }

        return $paid->whereHas('approvals', function (Builder $approvals) use ($user): void {
            $approvals->where('expense_approvals.user_id', $user->id)
                ->where('action', 'approved');
        });
    }

    private function historyTabQuery(User $user): Builder
    {
        if ($user->isFinanceTeam()) {
            return $this->applyVisibilityScope(
                $this->constrainFullyPaid(ExpenseClaim::query()),
                $user,
            );
        }

        return ExpenseClaim::query()->where(function (Builder $inner) use ($user): void {
            $inner->whereHas('approvals', function (Builder $approvals) use ($user): void {
                $approvals->where('expense_approvals.user_id', $user->id);
            })->orWhereIn(
                'expense_claims.id',
                $this->queueQuery($user)->select('expense_claims.id'),
            );
        });
    }

    /**
     * Rejected claims in this user's centers. Admin keeps organization-wide visibility.
     * Director, center manager, and coordinator stay inside their assigned centers.
     */
    private function rejectedCenterQuery(User $user): Builder
    {
        $query = ExpenseClaim::query();
        $centers = $this->expenseCenterIds($user);
        if ($centers === null) {
            return $query;
        }

        return $query->whereIn('expense_claims.center_id', $centers === [] ? [-1] : $centers);
    }

    /**
     * Claims still open at this stage. A stored decision closes the stage for
     * every other user of that role, including when the status column is stale.
     */
    private function whereWaitingAt(Builder $query, int $level): Builder
    {
        $query->whereIn('status', [
            ExpenseClaimStatus::PendingCenterManager->value,
            ExpenseClaimStatus::PendingCenterCoordinator->value,
            ExpenseClaimStatus::PendingDirector->value,
            ExpenseClaimStatus::PendingFinal->value,
        ])->where(fn (Builder $query) => $this->constrainNotFullyPaid($query));

        if ($level === 1) {
            return $query
                ->whereDoesntHave('createdBy', fn (Builder $creator): Builder => $creator->where('role', UserRole::CenterManager->value))
                ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals->where('level', 1));
        }

        return $this->wherePriorStagesApproved(
            $query->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals->where('level', $level)),
            $level,
        );
    }

    private function wherePriorStagesApproved(Builder $query, int $beforeLevel): Builder
    {
        $approvedAt = fn (int $level): Closure => fn (Builder $approvals): Builder => $approvals
            ->where('level', $level)
            ->where('action', 'approved');

        return $query->where(function (Builder $ready) use ($approvedAt, $beforeLevel): void {
            $ready->where(function (Builder $managerClaim) use ($approvedAt, $beforeLevel): void {
                $managerClaim->whereHas('createdBy', fn (Builder $creator): Builder => $creator->where('role', UserRole::CenterManager->value));
                for ($level = 2; $level < $beforeLevel; $level++) {
                    $managerClaim->whereHas('approvals', $approvedAt($level));
                }
            })->orWhere(function (Builder $mobilizerClaim) use ($approvedAt, $beforeLevel): void {
                $mobilizerClaim->whereDoesntHave('createdBy', fn (Builder $creator): Builder => $creator->where('role', UserRole::CenterManager->value));
                for ($level = 1; $level < $beforeLevel; $level++) {
                    $mobilizerClaim->whereHas('approvals', $approvedAt($level));
                }
            });
        });
    }

    public function pendingPaymentQuery(User $user): Builder
    {
        $query = ExpenseClaim::query()
            ->where(fn (Builder $inner) => $this->constrainNotFullyPaid($inner))
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->where(function (Builder $inner): void {
                $inner->where('status', ExpenseClaimStatus::Approved->value)
                    ->orWhere('status', ExpenseClaimStatus::PendingFinal->value);
            })
            ->where('created_by_user_id', '!=', $user->id)
            ->where('status', '!=', ExpenseClaimStatus::Rejected->value)
            ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals->where('action', 'rejected'));

        if ($user->isFinanceTeam()) {
            $query->whereHas('approvals', fn (Builder $approvals): Builder => $approvals
                ->where('level', 3)
                ->where('action', 'approved'));
        }

        return $this->applyVisibilityScope($query, $user);
    }

    public function ownPendingCount(User $user): int
    {
        return ExpenseClaim::query()
            ->where('created_by_user_id', $user->id)
            ->whereIn('status', [
                ExpenseClaimStatus::PendingCenterManager->value,
                ExpenseClaimStatus::PendingCenterCoordinator->value,
                ExpenseClaimStatus::PendingDirector->value,
                ExpenseClaimStatus::PendingFinal->value,
                ExpenseClaimStatus::NeedsResolution->value,
            ])
            ->count();
    }

    public function claimantDesignation(ExpenseClaim $claim): string
    {
        $written = trim((string) ($claim->employee?->designation ?? ''));
        if ($written !== '') {
            return $written;
        }

        $staff = trim((string) ($claim->employee?->staff_role ?? ''));
        if ($staff !== '') {
            return CenterStaffRole::tryFromMixed($staff)->label();
        }

        return $claim->createdBy?->roleEnum()->label() ?? '';
    }

    public function pendingCountFor(?User $user): int
    {
        if (! $user instanceof User) {
            return 0;
        }

        return $this->queueQuery($user)->count();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(ExpenseClaim $claim): array
    {
        return [
            'id' => $claim->id,
            'claim_number' => $claim->claim_number,
            'payment_reference' => \App\Support\ExpensePaymentReference::forLedger($claim->payment, $claim),
            'status' => $claim->status->value,
            'status_label' => $claim->displayStatus(),
            'payment_status' => $claim->payment_status->value,
            'payment_status_label' => $claim->paymentStatusLabel(),
            'payment_badge_label' => $claim->paymentBadgeLabel(),
            'is_paid' => $claim->isFullyPaid(),
            'is_partially_paid' => $claim->isPartiallyPaid(),
            'payment_type' => $claim->payment_type?->value,
            'payment_type_label' => $claim->displayPaymentTypeLabel(),
            'suggested_payment_type' => $claim->payment_type?->value,
            'suggested_payment_type_label' => $claim->payment_type?->label() ?? 'Reimbursement',
            'actual_payment_type' => $claim->verifiedPaymentMethod(),
            'actual_payment_type_label' => $claim->verifiedPaymentMethodLabel(),
            'payment_options' => [
                ['value' => 'vendor_payment', 'label' => 'Direct Payment to Vendor'],
                ['value' => 'wallet', 'label' => 'Settle with Center Wallet'],
            ],
            'legacy_reimbursement' => $claim->payment_type === null
                || $claim->payment_type === ExpensePaymentType::Reimbursement,
            'expense_classification' => $claim->expense_classification?->value,
            'expense_classification_label' => $claim->expense_classification?->label(),
            'vendor_id' => $claim->vendor_id,
            'vendor_name' => $claim->vendor?->name,
            'vendor_bank' => $this->vendorBankPayload($claim),
            'employee_bank' => $this->employeeBankPayload($claim),
            'wallet_name' => $claim->walletDisplayName(),
            'payee_name' => $claim->cardPayeeName(),
            'wallet_settlement_status' => $claim->wallet_settlement_status,
            'wallet_settled_at' => $claim->wallet_settled_at?->toDateTimeString(),
            'actual_paid_date' => $claim->actual_paid_date?->toDateString(),
            'wallet_confirmation_required' => $claim->usesCenterWallet() && $claim->pendingApprovalLevel() === 1 && $claim->wallet_confirmed_at === null,
            'wallet' => ($claim->usesCenterWallet() || $this->awaitingPayment($claim)) ? $this->settlementWalletPreview($claim) : null,
            'settlement_action' => $this->settlementAction($claim),
            'current_level' => $claim->current_level,
            'total_amount' => number_format((float) $claim->total_amount, 2, '.', ''),
            'updated_at' => $claim->updated_at?->toDateTimeString(),
            'content_revision' => (int) $claim->content_revision,
            'editable' => $this->claimIsEditable($claim),
            'edit_locked' => $this->hasFirstApproval($claim),
            'edit_lock_message' => $this->hasFirstApproval($claim)
                ? 'This expense has been approved and can no longer be edited.'
                : null,
            'last_edited_at' => $claim->edits->last()?->created_at?->toDateTimeString(),
            'last_edited_by' => $claim->edits->last()?->user?->name,
            'employee_name' => $claim->employee?->full_name ?: $claim->createdBy?->name,
            'employee_designation' => $this->claimantDesignation($claim),
            'employee_role' => $claim->createdBy?->roleEnum()->label() ?? '',
            'center_name' => $claim->center?->name,
            'center_id' => $claim->center_id,
            'submitted_at' => $claim->submitted_at?->toDateTimeString(),
            'final_approved_at' => $claim->final_approved_at?->toDateTimeString(),
            'rejected_at' => $claim->rejected_at?->toDateTimeString(),
            'rejection_remarks' => $claim->rejection_remarks,
            'items' => $claim->items->map(function (ExpenseItem $item): array {
                $attachments = $this->attachmentPayload($item);

                return [
                'id' => $item->id,
                'expense_date' => $item->expense_date?->toDateString(),
                'type' => $item->typeCode(),
                'type_label' => $item->typeLabel(),
                'expense_classification' => $item->expense_classification?->value,
                'expense_classification_label' => $item->expense_classification?->label(),
                'amount' => number_format((float) $item->amount, 2, '.', ''),
                'description' => $item->description,
                'has_receipt' => $attachments !== [],
                'attachment_count' => count($attachments),
                'attachments' => $attachments,
                'travel_from' => $item->travel_from,
                'travel_to' => $item->travel_to,
                'travel_km' => $item->travel_km,
                'travel_mode' => $item->travel_mode,
                'recorded_km' => $item->recorded_km,
                'eligible_km' => $item->eligible_km,
                'km_rate' => $item->km_rate,
                'monthly_km_used' => $item->monthly_km_used,
                'monthly_km_limit' => $item->monthly_km_limit,
                'travel_from_latitude' => $item->travel_from_latitude,
                'travel_from_longitude' => $item->travel_from_longitude,
                'travel_to_latitude' => $item->travel_to_latitude,
                'travel_to_longitude' => $item->travel_to_longitude,
                'travel_from_source' => $item->travel_from_source,
                'travel_to_source' => $item->travel_to_source,
                'gps_from_address' => $item->gps_from_address,
                'gps_to_address' => $item->gps_to_address,
                ];
            })->values()->all(),
            'can_decide' => ($actor = request()->user()) instanceof User ? $this->canDecide($actor, $claim) : false,
            'can_approve' => ($actor = request()->user()) instanceof User ? $this->canDecide($actor, $claim) : false,
            'can_reject' => ($actor = request()->user()) instanceof User ? $this->canDecide($actor, $claim) : false,
            'can_reject_payment' => ($actor = request()->user()) instanceof User ? $this->canRejectPendingPayment($actor, $claim) : false,
            'already_approved' => ($actor = request()->user()) instanceof User ? $this->userHasApproved($actor, $claim) : false,
            'current_approval_stage' => $claim->pendingApprovalLevel(),
            'individual_approval_status' => ($actor = request()->user()) instanceof User ? $this->individualApprovalStatus($actor, $claim) : null,
            'remaining_required_approvals' => $this->remainingRequiredApprovals($claim),
            'can_pay' => ($actor = request()->user()) instanceof User ? $this->canRecordPayment($actor, $claim) : false,
            'director_approval_progress' => $this->directorApprovals->progressLabel($claim),
            'approvals' => $claim->approvals->map(fn (ExpenseApproval $approval): array => [
                'level' => $approval->level,
                'action' => $approval->action,
                'user_id' => $approval->user_id,
                'approver_name' => $approval->approver_name,
                'role' => $approval->role,
                'remarks' => $approval->remarks,
                'created_at' => $approval->created_at?->toDateTimeString(),
            ])->values()->all(),
            'approval_history' => $this->approvalHistoryLines($claim),
            'pending_approval' => $this->pendingApprovalText($claim),
            'pending_with' => $this->pendingWithText($claim),
            'reminder' => app(ExpenseReminderService::class)->payload(
                request()->user() instanceof User ? request()->user() : null,
                $claim,
            ),
            'timeline' => $this->timeline->forClaim($claim),
            'payment' => $claim->payment === null ? null : [
                'amount' => number_format((float) $claim->payment->amount, 2, '.', ''),
                'payment_mode' => $claim->payment->payment_mode,
                'payment_mode_label' => self::paymentModeLabel((string) $claim->payment->payment_mode),
                'payment_reference' => $claim->payment->payment_reference,
                'reference_number' => $claim->payment->reference_number,
                'paid_on' => $claim->payment->paid_on?->toDateString(),
                'remarks' => $claim->payment->remarks,
                'paid_by_name' => $claim->payment->paid_by_name,
                'paid_at' => $claim->payment->paid_at?->toDateTimeString(),
                'center_id' => $claim->payment->center_id,
                'has_proof' => filled($claim->payment->attachment_path),
            ],
            'interest' => $this->interestPayload($claim),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function interestPayload(ExpenseClaim $claim): ?array
    {
        $actor = request()->user();
        if (! $actor instanceof User || ! app(ExpenseInterestAccess::class)->canView($actor)) {
            return null;
        }
        if (! app(\App\Services\OrganizationAccessService::class)->centerQuery($actor)->whereKey($claim->center_id)->exists()) {
            return null;
        }
        if (! in_array($claim->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true)) {
            return null;
        }

        $statement = app(ExpenseInterestCalculator::class)->statement($claim);

        return [
            'original_paid_amount' => $statement['original_paid_amount'],
            'actual_paid_date' => $statement['actual_paid_date'],
            'recorded_paid_date' => $statement['recorded_paid_date'],
            'paid_date_verified' => $statement['paid_date_verified'],
            'monthly_interest_rate' => $statement['monthly_interest_rate'],
            'accrued_interest' => $statement['accrued_interest'],
            'total_including_interest' => $statement['total_including_interest'],
            'adjusted_principal' => $statement['adjusted_principal'],
            'active_principal' => $statement['active_principal'],
            'interest_status' => $statement['interest_status'],
            'interest_status_label' => $statement['interest_status_label'],
            'closure_date' => $statement['closure_date'],
            'payment_type_label' => $statement['payment_type_label'],
        ];
    }

    /**
     * @return list<string>
     */
    public function approvalHistoryLines(ExpenseClaim $claim): array
    {
        $claim->loadMissing('approvals');

        return $claim->approvals
            ->map(function (ExpenseApproval $approval): string {
                $when = $approval->created_at?->format('d M Y H:i');
                $line = sprintf(
                    'Level %d %s by %s (%s)%s',
                    $approval->level,
                    $approval->action,
                    $approval->approver_name,
                    $approval->role,
                    $when ? ' on '.$when : '',
                );

                if (filled($approval->remarks)) {
                    $line .= ' — '.$approval->remarks;
                }

                return $line;
            })
            ->values()
            ->all();
    }

    public function pendingWithText(ExpenseClaim $claim): ?string
    {
        if ($claim->payment_status === ExpensePaymentStatus::Paid
            || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet
            || $claim->status === ExpenseClaimStatus::Rejected
            || $claim->status === ExpenseClaimStatus::Draft) {
            return null;
        }

        if ($claim->status === ExpenseClaimStatus::Approved && $claim->payment_status === ExpensePaymentStatus::Unpaid) {
            return 'Payment';
        }

        return $this->pendingApprovalText($claim);
    }

    public function pendingApprovalText(ExpenseClaim $claim): ?string
    {
        $level = $this->pendingLevel($claim);
        if ($level === null) {
            return null;
        }

        $names = $this->pendingApproverNames($claim, $level);
        $stage = $this->stageLabel($level);

        if ($names === []) {
            return $stage.' — no approver is assigned';
        }

        return $stage.' — waiting on '.implode(', ', $names);
    }

    private function pendingLevel(ExpenseClaim $claim): ?int
    {
        return $claim->pendingApprovalLevel();
    }

    private function stageLabel(int $level): string
    {
        return match ($level) {
            1 => 'Center Manager',
            2 => 'Center Coordinator',
            3 => 'Director',
            4 => 'Admin',
            default => 'Level '.$level,
        };
    }

    /**
     * @return list<string>
     */
    private function pendingApproverNames(ExpenseClaim $claim, int $level): array
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        $claimantId = (int) $claim->created_by_user_id;
        $pool = match ($level) {
            1 => $center === null ? collect() : $this->approvers->managers($center, $claimantId),
            2 => $center === null ? collect() : $this->approvers->coordinators($center, $claimantId),
            3 => $this->directorApprovals->pendingDirectorNames($claim),
            4 => $this->approvers->admins($claimantId),
            default => [],
        };

        if ($level === 3) {
            return $pool;
        }

        return $pool->map(fn (User $user): string => $user->name)->values()->all();
    }

    private function firstMissingApprovalLevel(ExpenseClaim $claim, int $beforeLevel): ?int
    {
        $start = $this->openingLevel($claim);

        for ($level = $start; $level < $beforeLevel; $level++) {
            $recorded = $claim->approvals()
                ->where('level', $level)
                ->where('action', 'approved')
                ->exists();

            if (! $recorded) {
                return $level;
            }
        }

        return null;
    }

    private function submitLocked(User $user, ExpenseClaim $claim): void
    {
        if ($claim->status !== ExpenseClaimStatus::Draft) {
            throw ValidationException::withMessages([
                'status' => 'This claim has already been submitted.',
            ]);
        }

        $claim->load('items');
        if ($claim->items->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one expense before submitting.',
            ]);
        }

        $claim->update([
            'submitted_at' => now(),
            'total_amount' => $claim->items->sum(fn (ExpenseItem $item) => (float) $item->amount),
        ]);
        $claim->refresh();
        if ($claim->usesCenterWallet()) {
            $this->wallets->assertCanAllocate($claim);
        }
        $this->budgets->assertCanSpend($claim);
        $this->budgets->reserve($claim);
        $claim->loadMissing(['createdBy', 'center']);
        if ($claim->createdBy?->isCenterManager() === true) {
            $center = $claim->center;
            if (! $center instanceof Center || $this->approvers->coordinators($center, (int) $claim->created_by_user_id)->isEmpty()) {
                throw ValidationException::withMessages([
                    'center' => 'No Center Coordinator is assigned to this center. Assign a coordinator before submitting this expense.',
                ]);
            }
        }
        $this->selfTravel->reserve($user, $claim);
        $this->routeToLevel($claim, $this->openingLevel($claim), false);
        $fresh = $claim->fresh();
        $walletNote = $fresh->usesCenterWallet() ? ' It will be paid from the center wallet.' : '';
        $this->tellMobilizer(
            $fresh,
            'expense_submitted',
            'Expense submitted',
            'Your expense '.$fresh->claimNumber().' was submitted for approval.'.$walletNote,
        );
    }

    private function applyClassificationAndVendor(
        User $user,
        ExpenseClaim $claim,
        Center $center,
        ?string $expenseClassification,
        ?int $vendorId,
        bool $editing,
    ): void {
        $classification = null;
        if ($expenseClassification !== null && trim($expenseClassification) !== '') {
            $classification = ExpenseClassification::tryFrom($expenseClassification);
            if (! $classification instanceof ExpenseClassification) {
                throw ValidationException::withMessages([
                    'expense_classification' => 'Choose Asset / Capital or Revenue / Operating expense.',
                ]);
            }
        }

        $claim->loadMissing('items');
        $itemClassifications = $claim->items
            ->pluck('expense_classification')
            ->filter()
            ->unique()
            ->values();

        if ($user->isCenterManager()
            && ($claim->usesCenterWallet() || $claim->usesVendorPayment())
            && $itemClassifications->isEmpty()
            && $classification === null
            && $claim->expense_classification === null) {
            throw ValidationException::withMessages([
                'expense_classification' => 'Each expense item needs an expense type.',
            ]);
        }

        if ($classification !== null) {
            $claim->update(['expense_classification' => $classification]);
            $claim->items()->whereNull('expense_classification')->update([
                'expense_classification' => $classification,
            ]);
        } elseif ($itemClassifications->count() === 1) {
            $claim->update(['expense_classification' => $itemClassifications->first()]);
        } else {
            $claim->update(['expense_classification' => null]);
        }

        $paymentType = $claim->fresh()->payment_type;
        if ($paymentType === ExpensePaymentType::VendorPayment) {
            if ($vendorId === null || $vendorId < 1) {
                throw ValidationException::withMessages([
                    'vendor_id' => 'Select a vendor for vendor payment expenses.',
                ]);
            }
            $vendor = app(VendorService::class)->assertSelectableForCenter($user, $vendorId, (int) $center->id);
            $claim->update(['vendor_id' => $vendor->id]);
        } elseif ($claim->usesVendorPayment() === false) {
            $claim->update(['vendor_id' => null]);
        }
    }

    private function applyPaymentType(ExpenseClaim $claim, ?string $paymentType): void
    {
        if ($paymentType === null || trim($paymentType) === '') {
            if ($claim->payment_type === null) {
                $claim->update([
                    'payment_type' => ExpensePaymentType::Reimbursement,
                    'wallet_settlement_status' => 'not_applicable',
                ]);
            }

            return;
        }

        $type = ExpensePaymentType::tryFrom($paymentType);
        if (! $type instanceof ExpensePaymentType) {
            throw ValidationException::withMessages([
                'payment_type' => 'Choose Center Wallet / Petty Cash or Vendor Payment.',
            ]);
        }

        $claim->update([
            'payment_type' => $type,
            'wallet_settlement_status' => $type->usesCenterWallet() ? 'pending' : 'not_applicable',
            'wallet_confirmed_by' => null,
            'wallet_confirmed_at' => null,
        ]);
    }

    private function submissionCenter(User $user, ?int $requestedCenterId): Center
    {
        if ($user->isEmployeeUser()) {
            $employee = $user->employee;
            $center = $employee?->assignedCenters()->orderByDesc('employee_center_assignments.id')->first();
            if (! $center instanceof Center) {
                $center = $employee?->center;
            }
            if ($employee === null || ! $center instanceof Center) {
                throw ValidationException::withMessages([
                    'center' => 'This account is not assigned to a center.',
                ]);
            }

            return $center;
        }

        $managed = $user->managedCenters()->orderBy('centers.id')->get();
        $selected = $requestedCenterId ?? app(AdminCenterContext::class)->idFor($user);
        $center = $selected !== null
            ? $managed->firstWhere('id', $selected)
            : ($managed->count() === 1 ? $managed->first() : null);

        if (! $center instanceof Center) {
            throw ValidationException::withMessages([
                'center' => 'Choose the center this expense belongs to.',
            ]);
        }

        return $center;
    }

    private function submissionEmployeeId(User $user, Center $center): ?int
    {
        if ($user->isEmployeeUser()) {
            return $user->employee_id !== null ? (int) $user->employee_id : null;
        }

        $employee = $user->employee;

        return $employee !== null && (int) $employee->center_id === (int) $center->id
            ? (int) $employee->id
            : null;
    }

    private function openingLevel(ExpenseClaim $claim): int
    {
        $claim->loadMissing('createdBy');

        return $claim->createdBy?->isCenterManager() === true ? 2 : 1;
    }

    private function routeToLevel(ExpenseClaim $claim, int $level, bool $notifySubmitter = true): void
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        $claimantId = (int) $claim->created_by_user_id;

        if ($level >= 3) {
            $missing = $this->firstMissingApprovalLevel($claim, $level);
            if ($missing !== null) {
                $this->routeToLevel($claim, $missing, $notifySubmitter);

                return;
            }
        }

        if ($level === 3) {
            $pool = $center === null ? collect() : $this->approvers->directors($center, $claimantId);
            if ($pool->isEmpty()) {
                $this->block($claim, 3);

                return;
            }

            $claim->update([
                'status' => ExpenseClaimStatus::PendingDirector,
                'current_level' => 3,
                'blocked_level' => null,
                'designated_approver_id' => null,
            ]);
            $claim = $claim->fresh();
            $this->directorApprovals->ensureSnapshot($claim);
            $fresh = $claim->fresh();
            $pool = collect($this->directorApprovals->pendingDirectors($fresh));
            if ($pool->isEmpty()) {
                $pool = $center === null ? collect() : $this->approvers->directors($center, $claimantId);
            }
            $this->notifier->notifyUsers(
                $pool,
                $fresh,
                'expense_pending_level_3',
                'Expense awaiting director approval',
                $fresh->claimNumber().' is ready for director approval.',
                '/director/expenses/'.$fresh->id,
            );
            if ($notifySubmitter) {
                $this->tellMobilizer($fresh, 'expense_level_approved', 'Expense approved', $fresh->claimNumber().' moved to the next approver.');
            }

            return;
        }

        if ($level >= 4) {
            $pool = $this->approvers->admins($claimantId);
            if ($pool->isEmpty()) {
                $this->block($claim, 4);

                return;
            }

            $claim->update([
                'status' => ExpenseClaimStatus::PendingFinal,
                'current_level' => 4,
                'blocked_level' => null,
                'designated_approver_id' => null,
            ]);
            $fresh = $claim->fresh();
            $this->notifier->notifyUsers(
                $pool,
                $fresh,
                'expense_pending_final',
                'Expense awaiting final approval',
                $fresh->claimNumber().' is ready for final approval.',
                '/director/expenses/'.$fresh->id,
            );
            if ($notifySubmitter) {
                $this->tellMobilizer($fresh, 'expense_level_approved', 'Expense moved forward', $fresh->claimNumber().' was approved and is awaiting final approval.');
            }

            return;
        }

        $approvers = $center === null ? collect() : ($level === 1
            ? $this->approvers->managers($center, $claimantId)
            : $this->approvers->coordinators($center, $claimantId));

        if ($approvers->isEmpty()) {
            $this->block($claim, $level);

            return;
        }

        $claim->update([
            'status' => $level === 1
                ? ExpenseClaimStatus::PendingCenterManager
                : ExpenseClaimStatus::PendingCenterCoordinator,
            'current_level' => $level,
            'blocked_level' => null,
            'designated_approver_id' => $approvers->first()->id,
        ]);
        $fresh = $claim->fresh();
        $route = $level === 1
            ? '/manager/expenses/'.$fresh->id
            : '/director/expenses/'.$fresh->id;
        $this->notifier->notifyUsers(
            $approvers,
            $fresh,
            'expense_pending_level_'.$level,
            'Expense awaiting your approval',
            $fresh->claimNumber().' needs your approval.',
            $route,
        );

        if ($notifySubmitter && $level > 1) {
            $this->tellMobilizer($fresh, 'expense_level_approved', 'Expense approved', $fresh->claimNumber().' moved to the next approver.');
        }
    }

    private function block(ExpenseClaim $claim, int $level): void
    {
        $claim->update([
            'status' => ExpenseClaimStatus::NeedsResolution,
            'current_level' => $level,
            'blocked_level' => $level,
            'designated_approver_id' => null,
        ]);
        $fresh = $claim->fresh();
        $admins = User::query()
            ->where('is_active', true)
            ->where('role', UserRole::Admin->value)
            ->where('id', '!=', $fresh->created_by_user_id)
            ->get();
        $this->notifier->notifyUsers(
            $admins,
            $fresh,
            'expense_needs_resolution_'.$level,
            'Expense needs admin resolution',
            $fresh->claimNumber().' has no approver at level '.$level.'.',
            '/director/expenses/'.$fresh->id,
        );
        $this->tellMobilizer(
            $fresh,
            'expense_needs_resolution',
            'Expense waiting for admin',
            $fresh->claimNumber().' is waiting because an approver is not assigned.',
        );
    }

    public function canDecide(User $user, ExpenseClaim $claim): bool
    {
        try {
            $this->assertCanDecide($user, $claim);

            return true;
        } catch (ValidationException|HttpException) {
            return false;
        }
    }

    public function userHasApproved(User $user, ExpenseClaim $claim): bool
    {
        $claim->loadMissing('approvals');

        return $claim->approvals->contains(
            fn (ExpenseApproval $approval): bool => (int) $approval->user_id === (int) $user->id
                && $approval->action === 'approved',
        );
    }

    public function individualApprovalStatus(User $user, ExpenseClaim $claim): ?string
    {
        $claim->loadMissing('approvals');
        $decision = $claim->approvals
            ->first(fn (ExpenseApproval $approval): bool => (int) $approval->user_id === (int) $user->id);

        if ($decision instanceof ExpenseApproval) {
            return $decision->action === 'approved' ? 'approved' : 'rejected';
        }

        return $this->canDecide($user, $claim) ? 'pending' : null;
    }

    public function remainingRequiredApprovals(ExpenseClaim $claim): int
    {
        $level = $claim->pendingApprovalLevel();
        if ($level === 3 || $claim->status === ExpenseClaimStatus::PendingDirector) {
            return max(0, $this->directorApprovals->requiredCount($claim) - $this->directorApprovals->approvedCount($claim));
        }

        return $level === null ? 0 : 1;
    }

    private function assertCanDecide(User $user, ExpenseClaim $claim): int
    {
        $this->assertNotSelf($user, $claim);
        if (! $this->claimIsVisible($user, $claim)) {
            abort(403, 'This expense is outside your centers.');
        }

        if ($claim->status === ExpenseClaimStatus::NeedsResolution) {
            abort(403, 'This expense is waiting because an approver is not assigned.');
        }

        $level = $claim->pendingApprovalLevel();
        $matches = match ($level) {
            1 => $user->isCenterManager(),
            2 => $user->isCenterCoordinator(),
            3 => $user->isDirector(),
            4 => $user->isAdmin(),
            default => false,
        };

        if ($level === null || $matches !== true) {
            abort(403, 'This expense is not waiting for your approval.');
        }

        if ($level === 3) {
            if (! $this->directorApprovals->userCanDecide($user, $claim)) {
                abort(403, 'This expense is not waiting for your approval.');
            }
        } else {
            if (in_array($level, [1, 2], true) && ! $this->userCanActAtLevel($user, $claim, $level)) {
                abort(403, 'This expense is outside your center assignment.');
            }

            if ($claim->approvals()->where('level', $level)->exists()) {
                abort(403, 'This approval level has already been decided.');
            }
        }

        if ($this->firstMissingApprovalLevel($claim, $level) !== null) {
            abort(403, 'This expense is still waiting for an earlier approver.');
        }

        return $level;
    }

    /**
     * Move a claim whose stored status is behind its completed approvals.
     * Does not create, change, or delete approval rows.
     */
    public function syncOpenStage(ExpenseClaim $claim): ExpenseClaim
    {
        return DB::transaction(function () use ($claim): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if ($claim->status === ExpenseClaimStatus::NeedsResolution || ! $claim->status->isPendingApproval()) {
                return $claim->fresh($this->relations());
            }

            $level = $claim->pendingApprovalLevel();
            if ($level === null) {
                return $claim->fresh($this->relations());
            }

            $directorApproved = $this->directorApprovals->allApproved($claim);
            $stored = match ($claim->status) {
                ExpenseClaimStatus::PendingCenterManager => 1,
                ExpenseClaimStatus::PendingCenterCoordinator => 2,
                ExpenseClaimStatus::PendingDirector => 3,
                ExpenseClaimStatus::PendingFinal => $directorApproved ? 4 : 3,
                default => $level,
            };

            if ($stored === $level) {
                return $claim->fresh($this->relations());
            }

            $approvalIds = $claim->approvals()->orderBy('id')->pluck('id')->all();
            $this->routeToLevel($claim, $level, false);
            $claim = $claim->fresh($this->relations());
            $after = $claim->approvals()->orderBy('id')->pluck('id')->all();
            if ($after !== $approvalIds) {
                throw new \RuntimeException('Stage sync must not write an approval.');
            }

            return $claim;
        });
    }

    private function userCanActAtLevel(User $user, ExpenseClaim $claim, int $level): bool
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        if ($center === null) {
            return false;
        }

        $claimantId = (int) $claim->created_by_user_id;
        $pool = match ($level) {
            1 => $this->approvers->managers($center, $claimantId),
            2 => $this->approvers->coordinators($center, $claimantId),
            3 => $this->approvers->directors($center, $claimantId),
            default => collect(),
        };

        if ($pool->contains(fn (User $approver): bool => (int) $approver->id === (int) $user->id)) {
            return true;
        }

        return $level === 1 && $this->employeeAssignedToManager($user, $claim);
    }

    private function recordDecision(ExpenseClaim $claim, User $user, int $level, string $action, ?string $remarks): void
    {
        if ($level === 3) {
            if ($claim->approvals()->where('level', 3)->where('user_id', $user->id)->exists()) {
                abort(403, 'You have already decided on this expense.');
            }
        } elseif ($claim->approvals()->where('level', $level)->exists()) {
            abort(403, 'This approval level has already been decided.');
        }

        try {
            ExpenseApproval::query()->create([
                'expense_claim_id' => $claim->id,
                'level' => $level,
                'action' => $action,
                'user_id' => $user->id,
                'approver_name' => $user->name,
                'role' => $user->roleEnum()->label(),
                'remarks' => $remarks !== null ? trim($remarks) : null,
            ]);
        } catch (UniqueConstraintViolationException) {
            abort(403, 'This approval level has already been decided.');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, UploadedFile|null>  $receipts
     */
    private function replaceItems(
        ExpenseClaim $claim,
        User $user,
        array $items,
        array $receipts,
        bool $submit = false,
        ?string $paymentType = null,
        ?string $headerClassification = null,
    ): void {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Add at least one expense.',
            ]);
        }

        $payment = ExpensePaymentType::tryFrom((string) ($paymentType ?? $claim->payment_type?->value ?? ''));
        $managerWalletFlow = $user->isCenterManager()
            && $payment !== null
            && in_array($payment, [ExpensePaymentType::Wallet, ExpensePaymentType::VendorPayment], true);

        $previous = $claim->items()->orderBy('sort_order')->orderBy('id')->get()->values();
        $used = [];
        $selfDates = [];
        $selfKmByMonth = [];

        foreach (array_values($items) as $index => $item) {
            $rawType = (string) ($item['type'] ?? '');
            $type = ExpenseType::tryFrom($rawType);
            $centerCategory = $type === null && $user->isCenterManager()
                ? CenterExpenseCategory::tryFrom($rawType)
                : null;
            $catalogCategory = $type === null && $centerCategory === null && $user->isCenterManager()
                ? \App\Models\ExpenseCategoryCatalog::query()
                    ->where('code', $rawType)
                    ->where('is_active', true)
                    ->first()
                : null;
            $date = (string) ($item['expense_date'] ?? '');
            $description = trim((string) ($item['description'] ?? ''));
            $mode = (string) ($item['travel_mode'] ?? '');

            if (($type === null && $centerCategory === null && $catalogCategory === null) || $date === '' || $description === '') {
                throw ValidationException::withMessages([
                    'items' => 'Each expense needs a date, type, and description.',
                ]);
            }

            if ($date > AttendanceCalendar::today()->toDateString()) {
                throw ValidationException::withMessages([
                    'items' => 'Expense date cannot be in the future.',
                ]);
            }

            $isTravel = $type === ExpenseType::Travelling;

            if ($isTravel && ! in_array($mode, ['self', 'public'], true)) {
                throw ValidationException::withMessages([
                    'items' => 'Choose Self Travelling or Public Transport.',
                ]);
            }

            $stored = [
                'expense_date' => $date,
                'type' => $centerCategory ?? $type ?? $catalogCategory?->code,
                'description' => $description,
                'travel_mode' => $isTravel ? $mode : null,
                'travel_from' => $this->nullableString($item['travel_from'] ?? null),
                'travel_to' => $this->nullableString($item['travel_to'] ?? null),
                'travel_from_source' => $this->locationSource($item['travel_from_source'] ?? null),
                'travel_to_source' => $this->locationSource($item['travel_to_source'] ?? null),
                'sort_order' => $index,
                'expense_classification' => null,
            ];

            if ($centerCategory !== null || $catalogCategory !== null) {
                $rawClassification = (string) ($item['expense_classification'] ?? $headerClassification ?? '');
                $itemClassification = $rawClassification !== ''
                    ? ExpenseClassification::tryFrom($rawClassification)
                    : null;
                if ($managerWalletFlow && $submit && $itemClassification === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Each expense item needs an expense type (Asset / Capital or Revenue / Operating).',
                    ]);
                }
                if ($itemClassification !== null) {
                    $catalog = \App\Models\ExpenseCategoryCatalog::query()
                        ->where('code', $rawType)
                        ->where('is_active', true)
                        ->first();
                    if ($catalog === null || $catalog->classification !== $itemClassification) {
                        throw ValidationException::withMessages([
                            'items' => 'Expense category does not match the selected expense type.',
                        ]);
                    }
                    $stored['expense_classification'] = $itemClassification;
                }
            }

            if ($isTravel && $mode === 'self') {
                if (isset($selfDates[$date])) {
                    throw ValidationException::withMessages([
                        'items' => 'Self Travelling is already included for '.$date.'.',
                    ]);
                }
                $selfDates[$date] = true;
                $this->selfTravel->assertNoDuplicate($user, $date, $claim->id);
                $month = substr($date, 0, 7);
                $quote = $this->selfTravel->assertAvailable($user, $date, $claim->id, $selfKmByMonth[$month] ?? 0.0);
                $selfKmByMonth[$month] = ($selfKmByMonth[$month] ?? 0) + (float) $quote['eligible_km'];
                $stored['amount'] = $quote['amount'];
                $stored['travel_km'] = $quote['eligible_km'];
                $stored['recorded_km'] = $quote['recorded_km'];
                $stored['eligible_km'] = $quote['eligible_km'];
                $stored['km_rate'] = $quote['km_rate'];
                $stored['monthly_km_used'] = $quote['monthly_km_used'];
                $stored['monthly_km_limit'] = $quote['monthly_km_limit'];
                $stored['travel_from_latitude'] = $quote['from']['latitude'];
                $stored['travel_from_longitude'] = $quote['from']['longitude'];
                $stored['travel_to_latitude'] = $quote['to']['latitude'];
                $stored['travel_to_longitude'] = $quote['to']['longitude'];
                $stored['gps_from_address'] = $this->nullableString($item['gps_from_address'] ?? null);
                $stored['gps_to_address'] = $this->nullableString($item['gps_to_address'] ?? null);
            } else {
                $amount = round((float) ($item['amount'] ?? 0), 2);
                if ($amount <= 0 || $amount > 9999999.99) {
                    throw ValidationException::withMessages([
                        'items' => 'Each expense needs a valid amount.',
                    ]);
                }
                if ($isTravel && ($stored['travel_from'] === null || $stored['travel_to'] === null)) {
                    throw ValidationException::withMessages([
                        'items' => 'Public Transport needs a from and to location.',
                    ]);
                }
                $stored['amount'] = $amount;
                $stored['travel_km'] = null;
            }

            $old = null;
            $itemId = (int) ($item['id'] ?? 0);
            if ($itemId > 0) {
                $old = $previous->first(fn (ExpenseItem $existing): bool => (int) $existing->id === $itemId && ! isset($used[$existing->id]));
            }
            if (! $old instanceof ExpenseItem) {
                $candidate = $previous->get($index);
                if ($candidate instanceof ExpenseItem && ! isset($used[$candidate->id])) {
                    $old = $candidate;
                }
            }

            if ($old instanceof ExpenseItem) {
                $used[$old->id] = true;
                $old->fill($stored)->save();
                $target = $old;
            } else {
                $target = $claim->items()->create($stored);
            }

            $this->syncAttachments($target, $user, $claim, $item, $receipts[$index] ?? null);
        }

        $previous->each(function (ExpenseItem $item) use ($used): void {
            if (isset($used[$item->id])) {
                return;
            }
            $item->load('attachments');
            foreach ($item->attachments as $attachment) {
                $this->retireAttachment($attachment);
            }
            if (filled($item->receipt_path) && filled($item->receipt_disk)) {
                $this->retiredFiles[] = [$item->receipt_disk, $item->receipt_path];
                $item->forceFill(['receipt_path' => null])->save();
            }
            $item->delete();
        });
    }

    /**
     * @return array{receipt_disk: string, receipt_path: string, receipt_original_name: string, receipt_mime: ?string}
     */
    private function storeReceiptFile(UploadedFile $file, ExpenseClaim $claim): array
    {
        $this->assertReceipt($file);
        $path = $file->store('expenses/'.$claim->id, 'local');

        return [
            'receipt_disk' => 'local',
            'receipt_path' => $path,
            'receipt_original_name' => $file->getClientOriginalName(),
            'receipt_mime' => $file->getMimeType(),
        ];
    }

    /**
     * @return array{receipt_disk: string, receipt_path: string, receipt_original_name: string, receipt_mime: ?string}
     */
    private function consumeReceiptToken(User $user, string $token, ExpenseClaim $claim): array
    {
        $upload = ExpenseReceiptUpload::query()
            ->where('user_id', $user->id)
            ->where('token', $token)
            ->whereNull('consumed_at')
            ->first();
        if ($upload === null || ! Storage::disk($upload->disk)->exists($upload->path)) {
            throw ValidationException::withMessages([
                'receipts' => 'Upload the receipt again. The previous upload was not saved.',
            ]);
        }

        $target = 'expenses/'.$claim->id.'/'.basename($upload->path);
        Storage::disk($upload->disk)->move($upload->path, $target);
        $upload->forceFill([
            'path' => $target,
            'consumed_at' => now(),
        ])->save();

        return [
            'receipt_disk' => $upload->disk,
            'receipt_path' => $target,
            'receipt_original_name' => $upload->original_name,
            'receipt_mime' => $upload->mime,
        ];
    }

    private function locationSource(mixed $source): ?string
    {
        $source = $this->nullableString($source);

        return in_array($source, ['gps', 'manual'], true) ? $source : null;
    }

    private function assertReceipt(UploadedFile $file): void
    {
        $allowed = config('expenses.attachments.mimes', ['image/jpeg', 'image/png', 'application/pdf']);
        $maxBytes = max(1, (int) config('expenses.attachments.max_kilobytes', 10240)) * 1024;
        if (! in_array($file->getMimeType(), $allowed, true) || $file->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'receipts' => 'Attachments must be a JPG, JPEG, PNG, or PDF no larger than '.(int) ($maxBytes / 1024 / 1024).' MB.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncAttachments(ExpenseItem $item, User $user, ExpenseClaim $claim, array $payload, mixed $file): void
    {
        $this->materializeLegacyReceipt($item);
        $item->load('attachments');
        $tokens = [];
        foreach ((array) ($payload['attachment_tokens'] ?? []) as $token) {
            $token = $this->nullableString($token);
            if ($token !== null) {
                $tokens[] = $token;
            }
        }
        $single = $this->nullableString($payload['receipt_token'] ?? null);
        if ($single !== null && ! in_array($single, $tokens, true)) {
            $tokens[] = $single;
        }

        $keepSpecified = array_key_exists('keep_attachment_ids', $payload);
        $incomingFile = $file instanceof UploadedFile;
        if (! $keepSpecified && ($incomingFile || $tokens !== [])) {
            foreach ($item->attachments as $attachment) {
                $this->retireAttachment($attachment);
            }
        } elseif ($keepSpecified) {
            $keep = array_map('strval', (array) $payload['keep_attachment_ids']);
            if (in_array('legacy', $keep, true)) {
                $legacy = $item->attachments->first();
                if ($legacy instanceof ExpenseItemAttachment) {
                    $keep[] = (string) $legacy->id;
                }
            }
            foreach ($item->attachments as $attachment) {
                if (! in_array((string) $attachment->id, $keep, true)) {
                    $this->retireAttachment($attachment);
                }
            }
        }

        $sort = (int) $item->attachments()->max('sort_order');
        foreach ($tokens as $token) {
            $this->storeAttachmentRow($item, $user, $this->consumeReceiptToken($user, $token, $claim), ++$sort);
        }
        if ($incomingFile) {
            $this->storeAttachmentRow($item, $user, $this->storeReceiptFile($file, $claim), ++$sort);
        }

        $rows = $item->attachments()->orderBy('sort_order')->orderBy('id')->get();
        $max = max(1, (int) config('expenses.attachments.max_count', 10));
        if ($rows->count() > $max) {
            throw ValidationException::withMessages([
                'attachments' => 'An expense can have at most '.$max.' attachments.',
            ]);
        }

        $first = $rows->first();
        $item->forceFill([
            'receipt_disk' => $first?->disk,
            'receipt_path' => $first?->path,
            'receipt_original_name' => $first?->original_name,
            'receipt_mime' => $first?->mime,
        ])->save();
    }

    private function materializeLegacyReceipt(ExpenseItem $item): void
    {
        if ($item->attachments()->exists() || ! filled($item->receipt_path) || ! filled($item->receipt_disk)) {
            return;
        }

        $item->attachments()->create([
            'disk' => $item->receipt_disk,
            'path' => $item->receipt_path,
            'original_name' => $item->receipt_original_name ?: 'receipt',
            'mime' => $item->receipt_mime,
            'size' => Storage::disk($item->receipt_disk)->exists($item->receipt_path)
                ? Storage::disk($item->receipt_disk)->size($item->receipt_path)
                : null,
            'sort_order' => 0,
        ]);
    }

    /**
     * @param  array{receipt_disk: string, receipt_path: string, receipt_original_name: string, receipt_mime: ?string}  $stored
     */
    private function storeAttachmentRow(ExpenseItem $item, User $user, array $stored, int $sort): void
    {
        $item->attachments()->create([
            'disk' => $stored['receipt_disk'],
            'path' => $stored['receipt_path'],
            'original_name' => $stored['receipt_original_name'] ?: 'attachment',
            'mime' => $stored['receipt_mime'],
            'size' => Storage::disk($stored['receipt_disk'])->exists($stored['receipt_path'])
                ? Storage::disk($stored['receipt_disk'])->size($stored['receipt_path'])
                : null,
            'sort_order' => $sort,
            'uploaded_by' => $user->id,
        ]);
    }

    private function retireAttachment(ExpenseItemAttachment $attachment): void
    {
        $shared = ExpenseItemAttachment::query()
            ->where('disk', $attachment->disk)
            ->where('path', $attachment->path)
            ->whereKeyNot($attachment->id)
            ->exists();
        if (! $shared && filled($attachment->path) && filled($attachment->disk)) {
            $this->retiredFiles[] = [$attachment->disk, $attachment->path];
        }
        $attachment->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function attachmentPayload(ExpenseItem $item): array
    {
        $item->loadMissing('attachments');
        if ($item->attachments->isNotEmpty()) {
            return $item->attachments->map(fn (ExpenseItemAttachment $attachment): array => [
                'id' => $attachment->id,
                'name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => $attachment->size,
                'is_image' => $attachment->isImage(),
                'is_pdf' => $attachment->isPdf(),
                'uploaded_at' => $attachment->created_at?->toDateTimeString(),
            ])->values()->all();
        }

        if (! filled($item->receipt_path)) {
            return [];
        }

        $mime = strtolower((string) $item->receipt_mime);

        return [[
            'id' => 'legacy',
            'name' => $item->receipt_original_name ?: 'receipt',
            'mime' => $item->receipt_mime,
            'size' => null,
            'is_image' => str_starts_with($mime, 'image/'),
            'is_pdf' => $mime === 'application/pdf',
            'uploaded_at' => $item->created_at?->toDateTimeString(),
        ]];
    }

    public function claimIsEditable(ExpenseClaim $claim): bool
    {
        if ($this->hasFirstApproval($claim)) {
            return false;
        }
        if (in_array($claim->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true)) {
            return false;
        }

        return $claim->status === ExpenseClaimStatus::Draft || $claim->status->isPendingApproval();
    }

    public function hasFirstApproval(ExpenseClaim $claim): bool
    {
        $claim->loadMissing('approvals');

        return $claim->approvals->contains(fn (ExpenseApproval $approval): bool => $approval->action === 'approved');
    }

    private function assertOwnerCanEdit(ExpenseClaim $claim): void
    {
        if ($this->claimIsEditable($claim)) {
            return;
        }

        throw ValidationException::withMessages([
            'status' => $this->hasFirstApproval($claim)
                ? 'This expense has been approved and can no longer be edited.'
                : 'This expense can no longer be edited.',
        ]);
    }

    private function tellMobilizer(ExpenseClaim $claim, string $type, string $title, string $body): void
    {
        $mobilizer = $claim->createdBy;
        if (! $mobilizer instanceof User) {
            return;
        }

        $this->notifier->notifyUser($mobilizer, $claim, $type, $title, $body, '/expenses/'.$claim->id);
    }

    private function assertOwner(User $user, ExpenseClaim $claim): void
    {
        abort_unless((int) $claim->created_by_user_id === (int) $user->id, 403, 'You can only change your own expenses.');
    }

    private function assertNotSelf(User $user, ExpenseClaim $claim): void
    {
        if ((int) $claim->created_by_user_id === (int) $user->id) {
            abort(403, 'You cannot approve your own expense.');
        }
    }

    private function centerIsVisible(User $user, int $centerId): bool
    {
        $visible = $this->expenseCenterIds($user);

        return $visible === null || in_array($centerId, $visible, true);
    }

    private function claimIsVisible(User $user, ExpenseClaim $claim): bool
    {
        return $this->centerIsVisible($user, (int) $claim->center_id)
            || $this->employeeAssignedToManager($user, $claim);
    }

    private function financeCanView(User $user, ExpenseClaim $claim): bool
    {
        if ($claim->status === ExpenseClaimStatus::Rejected
            || $claim->payment_status === ExpensePaymentStatus::Paid
            || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet
            || $claim->isFullyPaid()
            || ($claim->isPartiallyPaid() && ! $claim->isFullyPaid())
            || $this->canRecordPayment($user, $claim)) {
            return true;
        }

        if ($claim->payment_status !== ExpensePaymentStatus::Unpaid
            || $claim->isFullyPaid()
            || ! in_array($claim->status, [ExpenseClaimStatus::Approved, ExpenseClaimStatus::PendingFinal], true)) {
            return false;
        }

        $claim->loadMissing('approvals');

        return $claim->approvals->contains(
            fn ($approval): bool => (int) $approval->level === 3 && $approval->action === 'approved',
        ) && ! $claim->approvals->contains(
            fn ($approval): bool => $approval->action === 'rejected',
        );
    }

    /**
     * @return array{account_holder: ?string, bank_name: ?string, account_number: ?string, ifsc: ?string}|null
     */
    private function vendorBankPayload(ExpenseClaim $claim): ?array
    {
        $vendor = $claim->vendor;
        if ($vendor === null) {
            return null;
        }

        return [
            'account_holder' => $vendor->bank_account_holder,
            'bank_name' => $vendor->bank_name,
            'account_number' => $vendor->bank_account_number,
            'ifsc' => $vendor->bank_ifsc,
        ];
    }

    /**
     * @return array{account_holder: ?string, bank_name: ?string, account_number: ?string, ifsc: ?string, branch: ?string}|null
     */
    private function employeeBankPayload(ExpenseClaim $claim): ?array
    {
        $claim->loadMissing('employee.bankDetails');
        $bank = $claim->employee?->bankDetails
            ?->firstWhere('is_current', true)
            ?? $claim->employee?->bankDetails?->first();
        if ($bank === null) {
            return null;
        }

        return [
            'account_holder' => $bank->account_holder_name,
            'bank_name' => $bank->bank_name,
            'account_number' => $bank->account_number,
            'ifsc' => $bank->ifsc_code,
            'branch' => $bank->branch_name,
        ];
    }

    private function employeeAssignedToManager(User $user, ExpenseClaim $claim): bool
    {
        if (! $user->isCenterManager() || $user->isCenterLogin()) {
            return false;
        }

        $centers = $this->expenseCenterIds($user) ?? [];
        $employee = $claim->relationLoaded('employee') ? $claim->employee : $claim->employee()->first();
        if ($employee === null || $centers === []) {
            return false;
        }

        foreach ($employee->assignedCenterIds() as $centerId) {
            if (in_array($centerId, $centers, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A mobilizer claim stored against another center still belongs to the
     * center that employee is assigned to. The next approver follows that center.
     */
    private function alignCenterToActingManager(User $user, ExpenseClaim $claim): void
    {
        if (! $this->employeeAssignedToManager($user, $claim)) {
            return;
        }

        $centers = $this->expenseCenterIds($user) ?? [];
        if (in_array((int) $claim->center_id, $centers, true)) {
            return;
        }

        $employee = $claim->relationLoaded('employee') ? $claim->employee : $claim->employee()->first();
        if ($employee === null) {
            return;
        }

        $preferred = in_array((int) $employee->center_id, $centers, true)
            ? (int) $employee->center_id
            : (array_values(array_intersect($centers, $employee->assignedCenterIds()))[0] ?? null);
        $center = $preferred === null ? null : Center::query()->find($preferred);
        if (! $center instanceof Center) {
            return;
        }

        $claim->update([
            'center_id' => $center->id,
            'scheme_id' => $center->scheme_id,
        ]);
        $claim->unsetRelation('center');
    }

    private function awaitingPayment(ExpenseClaim $claim): bool
    {
        return ! $claim->isFullyPaid()
            && $claim->payment_status === ExpensePaymentStatus::Unpaid
            && $claim->status !== ExpenseClaimStatus::Rejected
            && (
                $claim->status === ExpenseClaimStatus::Approved
                || $claim->status === ExpenseClaimStatus::PendingFinal
            );
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function financePaymentScope(Builder $query): Builder
    {
        return $query->where(function (Builder $inner): void {
            $inner->where(function (Builder $pending): void {
                $pending->where('expense_claims.status', ExpenseClaimStatus::Approved->value)
                    ->where(fn (Builder $query) => $this->constrainNotFullyPaid($query))
                    ->where('expense_claims.payment_status', ExpensePaymentStatus::Unpaid->value)
                    ->whereHas('approvals', fn (Builder $approvals): Builder => $approvals
                        ->where('level', 3)
                        ->where('action', 'approved'))
                    ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals
                        ->where('action', 'rejected'));
            })->orWhere(fn (Builder $query) => $this->constrainFullyPaid($query))
                ->orWhere('expense_claims.status', ExpenseClaimStatus::Rejected->value);
        });
    }

    private function completeAfterDirectors(ExpenseClaim $claim): ExpenseClaim
    {
        $claim->update([
            'status' => ExpenseClaimStatus::Approved,
            'payment_status' => ExpensePaymentStatus::Unpaid,
            'current_level' => 3,
            'blocked_level' => null,
            'designated_approver_id' => null,
            'final_approved_at' => now(),
        ]);
        $fresh = $claim->fresh();
        $this->dismissAllDirectorPendingNotifications($fresh);
        $this->notifyPaymentTeam($fresh);
        $this->tellMobilizer(
            $fresh,
            'expense_approved',
            'Expense approved',
            'Your expense '.$fresh->claimNumber().' is approved and pending payment.',
        );

        return $claim->fresh($this->relations());
    }

    private function dismissDirectorPendingNotification(User $user, ExpenseClaim $claim): void
    {
        AppNotification::query()
            ->where('user_id', $user->id)
            ->where('dedupe_key', 'expense_pending_level_3:'.$claim->id.':'.$user->id)
            ->update(['read_at' => now()]);
    }

    private function dismissAllDirectorPendingNotifications(ExpenseClaim $claim): void
    {
        AppNotification::query()
            ->where('type', 'expense_pending_level_3')
            ->where('dedupe_key', 'like', 'expense_pending_level_3:'.$claim->id.':%')
            ->update(['read_at' => now()]);
    }

    private function dismissPendingLevelNotifications(ExpenseClaim $claim, int $level): void
    {
        if ($level < 1 || $level > 3) {
            return;
        }

        AppNotification::query()
            ->where('type', 'expense_pending_level_'.$level)
            ->where('dedupe_key', 'like', 'expense_pending_level_'.$level.':'.$claim->id.':%')
            ->update([
                'read_at' => now(),
                'dismissed_at' => now(),
            ]);
    }

    private function dismissPendingPaymentNotifications(ExpenseClaim $claim): void
    {
        AppNotification::query()
            ->where('type', 'expense_pending_payment')
            ->where('dedupe_key', 'like', 'expense_pending_payment:'.$claim->id.':%')
            ->update(['read_at' => now()]);
    }

    private function notifyFinanceRejection(ExpenseClaim $claim, User $actor, string $remarks): void
    {
        $claim->loadMissing(['center', 'createdBy']);
        $body = $claim->claimNumber().' was rejected by Finance. Remarks: '.$remarks;
        $title = 'Expense rejected by Finance';
        $type = 'expense_rejected_by_finance';

        $creator = $claim->createdBy;
        if ($creator instanceof User && (int) $creator->id !== (int) $actor->id) {
            $this->notifier->notifyUser($creator, $claim, $type, $title, $body, '/expenses/'.$claim->id);
        }

        if (! $claim->center instanceof Center) {
            return;
        }

        $claimantId = (int) $claim->created_by_user_id;
        foreach ($this->approvers->managers($claim->center, $claimantId) as $manager) {
            if ((int) $manager->id === (int) $actor->id) {
                continue;
            }
            $this->notifier->notifyUser($manager, $claim, $type, $title, $body, '/manager/expenses/'.$claim->id);
        }
        foreach ($this->approvers->coordinators($claim->center, $claimantId) as $coordinator) {
            if ((int) $coordinator->id === (int) $actor->id) {
                continue;
            }
            $this->notifier->notifyUser($coordinator, $claim, $type, $title, $body, '/director/expenses/'.$claim->id);
        }
        foreach ($this->approvers->directors($claim->center, $claimantId) as $director) {
            if ((int) $director->id === (int) $actor->id) {
                continue;
            }
            $this->notifier->notifyUser($director, $claim, $type, $title, $body, '/director/expenses/'.$claim->id);
        }
    }

    private function notifyPaymentTeam(ExpenseClaim $claim): void
    {
        $claim->loadMissing('center');
        $finance = User::query()
            ->where('is_active', true)
            ->where('role', UserRole::FinanceTeam->value)
            ->where('id', '!=', (int) $claim->created_by_user_id)
            ->whereHas('financeCenters', fn (Builder $centers): Builder => $centers->where('centers.id', (int) $claim->center_id))
            ->orderBy('id')
            ->get();
        $route = '/admin/expense-claims/'.$claim->id;

        if ($finance->isNotEmpty()) {
            $this->notifier->notifyUsers(
                $finance,
                $claim,
                'expense_pending_payment',
                'Expense awaiting payment',
                $claim->claimNumber().' is approved and waiting for payment.',
                $route,
            );

            return;
        }

        $watchers = $this->approvers->admins((int) $claim->created_by_user_id);
        if ($claim->center instanceof Center) {
            $watchers = $watchers->merge(
                $this->approvers->directors($claim->center, (int) $claim->created_by_user_id),
            );
        }

        $this->notifier->notifyUsers(
            $watchers,
            $claim,
            'expense_payment_unassigned',
            'No Finance Team user assigned',
            $claim->claimNumber().' is approved and waiting for payment, but no active Finance Team user is assigned to this center.',
            $route,
        );
    }

    /**
     * @return array{disk: ?string, path: ?string, name: ?string}
     */
    private function storePaymentProof(?UploadedFile $file, int $claimId): array
    {
        if (! $file instanceof UploadedFile) {
            return ['disk' => null, 'path' => null, 'name' => null];
        }

        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true) || $file->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'attachment' => 'Attach a JPG, PNG, WEBP, or PDF up to 5 MB.',
            ]);
        }

        return [
            'disk' => 'local',
            'path' => $file->store('expense-payments/'.$claimId, 'local'),
            'name' => $file->getClientOriginalName(),
        ];
    }

    public function centerHasActiveFinance(int $centerId): bool
    {
        return User::query()
            ->where('is_active', true)
            ->where('role', UserRole::FinanceTeam->value)
            ->whereHas('financeCenters', fn (Builder $centers): Builder => $centers->where('centers.id', $centerId))
            ->exists();
    }

    public function centerNeedsFinanceAssignment(ExpenseClaim $claim): bool
    {
        return $claim->status === ExpenseClaimStatus::Approved
            && $claim->payment_status === ExpensePaymentStatus::Unpaid
            && ! $this->centerHasActiveFinance((int) $claim->center_id);
    }

    public function missingFinanceAssignment(User $user): bool
    {
        if (! $user->isAdmin() && ! $user->isDirector()) {
            return false;
        }

        return $this->pendingPaymentQuery($user)
            ->whereDoesntHave('center.financeUsers', fn (Builder $finance): Builder => $finance->where('users.is_active', true))
            ->exists();
    }

    /**
     * @return array{
     *     assigned_centers: int,
     *     pending_count: int,
     *     pending_amount: string,
     *     paid_count: int,
     *     paid_amount: string,
     *     recent: Collection<int, ExpensePayment>,
     *     centers: list<array{center: string, payments: int, amount: string}>
     * }
     */
    public function financeDashboard(User $user): array
    {
        $centerIds = $this->access->visibleCenterIds($user);
        $pending = $this->pendingPaymentQuery($user);
        $paid = $this->paidTabQuery($user);
        $financial = app(ExpenseFinancialReportService::class)->summary($user, 'item_wise', []);

        return [
            'assigned_centers' => $centerIds === null ? Center::query()->count() : count($centerIds),
            'pending_count' => (clone $pending)->count(),
            'pending_amount' => number_format((float) (clone $pending)->sum('total_amount'), 2, '.', ''),
            'paid_count' => (clone $paid)->count(),
            'paid_amount' => number_format((float) (clone $paid)->sum('total_amount'), 2, '.', ''),
            'total_original_expenses' => $financial['total_original_expenses'] ?? $financial['total_expenses'],
            'total_accrued_interest' => $financial['total_accrued_interest'] ?? '₹0.00',
            'total_expenses_including_interest' => $financial['total_expenses_including_interest'] ?? $financial['total_expenses'],
            'interest_as_of' => $financial['as_of'] ?? now('Asia/Kolkata')->toDateString(),
            'recent' => $this->recentPayments($user, 8),
            'recent_settlements' => $this->recentSettlements($user, 8),
            'centers' => $this->centerPaymentSummary($user),
        ];
    }

    /**
     * @return list<array{center_id: int, center: string, payments: int, amount: string}>
     */
    public function centerPaymentSummary(User $user): array
    {
        $centers = $this->access->visibleCenterIds($user);
        $query = DB::table('expense_payments')
            ->join('expense_claims', 'expense_claims.id', '=', 'expense_payments.expense_claim_id')
            ->join('centers', 'centers.id', '=', 'expense_claims.center_id')
            ->selectRaw('centers.id as center_id, centers.name as center_name, count(expense_payments.id) as payments, sum(expense_payments.amount) as amount')
            ->groupBy('centers.id', 'centers.name')
            ->orderBy('centers.name');

        if (is_array($centers)) {
            $query->whereIn('expense_claims.center_id', $centers === [] ? [-1] : $centers);
        }

        return $query->get()->map(fn ($row): array => [
            'center_id' => (int) $row->center_id,
            'center' => (string) $row->center_name,
            'payments' => (int) $row->payments,
            'amount' => number_format((float) $row->amount, 2, '.', ''),
        ])->all();
    }

    /**
     * @return Collection<int, ExpensePayment>
     */
    public function recentPayments(User $user, int $limit = 20): Collection
    {
        return ExpensePayment::query()
            ->whereHas('claim', function (Builder $claim) use ($user): void {
                $this->applyVisibilityScope($claim, $user);
            })
            ->with(['claim.center', 'paidBy'])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentSettlements(User $user, int $limit = 8): array
    {
        $payments = $this->recentPayments($user, $limit)->map(function (ExpensePayment $payment): array {
            $payment->loadMissing('claim.center');

            return [
                'id' => $payment->id,
                'expense_claim_id' => $payment->expense_claim_id,
                'claim_number' => $payment->claim?->claimNumber(),
                'center_name' => $payment->claim?->center?->name,
                'amount' => number_format((float) $payment->amount, 2, '.', ''),
                'paid_on' => $payment->paid_on?->toDateString(),
                'payment_mode' => (string) $payment->payment_mode,
                'reference_number' => $payment->reference_number,
                'remarks' => $payment->remarks,
                'settled_at' => $payment->paid_at?->toDateTimeString() ?? $payment->created_at?->toDateTimeString(),
            ];
        });

        $wallet = $this->applyVisibilityScope(
            ExpenseClaim::query()
                ->where('payment_status', ExpensePaymentStatus::SettledViaWallet->value)
                ->with(['center', 'walletTransaction']),
            $user,
        )->latest('wallet_settled_at')->limit($limit)->get()->map(function (ExpenseClaim $claim): array {
            return [
                'id' => $claim->wallet_transaction_id,
                'expense_claim_id' => $claim->id,
                'claim_number' => $claim->claimNumber(),
                'center_name' => $claim->center?->name,
                'amount' => number_format((float) $claim->total_amount, 2, '.', ''),
                'paid_on' => $claim->wallet_settled_at?->toDateString(),
                'payment_mode' => 'wallet',
                'reference_number' => $claim->walletTransaction?->transaction_number,
                'remarks' => $claim->walletTransaction?->remarks,
                'settled_at' => $claim->wallet_settled_at?->toDateTimeString(),
            ];
        });

        return $payments->concat($wallet)
            ->sortByDesc('settled_at')
            ->take($limit)
            ->values()
            ->all();
    }

    public static function paymentModeLabel(string $mode): string
    {
        return match (strtolower(trim($mode))) {
            'cash' => 'Cash',
            'upi' => 'UPI',
            'bank_transfer' => 'Bank Transfer',
            'neft' => 'NEFT',
            'rtgs' => 'RTGS',
            'imps' => 'IMPS',
            'cheque' => 'Cheque',
            'wallet' => 'Wallet',
            default => $mode !== '' ? ucwords(str_replace('_', ' ', $mode)) : '—',
        };
    }
}
