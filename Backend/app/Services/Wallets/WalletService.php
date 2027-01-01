<?php

namespace App\Services\Wallets;

use App\Enums\CenterExpenseCategory;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Enums\UserRole;
use App\Enums\WalletEntryType;
use App\Enums\WalletTransactionType;
use App\Models\Center;
use App\Models\CenterWallet;
use App\Models\CenterWalletFundReturn;
use App\Models\CenterWalletFundTransfer;
use App\Models\CenterWalletReversal;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseCategoryCatalog;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\User;
use App\Services\Notifications\WalletNotifier;
use App\Services\OrganizationAccessService;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use App\Support\WalletLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class WalletService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly WalletNotifier $notifier,
    ) {}

    public function ensureForCenter(Center|int $center): CenterWallet
    {
        $centerId = $center instanceof Center ? (int) $center->id : $center;
        $existing = CenterWallet::query()->where('center_id', $centerId)->first();
        if ($existing instanceof CenterWallet) {
            return $existing;
        }

        try {
            return CenterWallet::query()->create([
                'center_id' => $centerId,
                'opening_balance' => '0.00',
                'balance' => '0.00',
                'low_balance_threshold' => '5000.00',
                'status' => 'active',
            ]);
        } catch (UniqueConstraintViolationException) {
            return CenterWallet::query()->where('center_id', $centerId)->firstOrFail();
        }
    }

    public function lockWallet(int $centerId): CenterWallet
    {
        $wallet = CenterWallet::query()->where('center_id', $centerId)->lockForUpdate()->first();
        if ($wallet instanceof CenterWallet) {
            return $wallet;
        }

        $this->ensureForCenter($centerId);

        return CenterWallet::query()->where('center_id', $centerId)->lockForUpdate()->firstOrFail();
    }

    public function visibleQuery(User $user): Builder
    {
        $query = CenterWallet::query()->with([
            'center.scheme',
            'center.primaryCenterManager',
            'center.centerManagers',
        ]);
        $ids = $this->access->visibleCenterIds($user);
        if ($ids === null) {
            return $query;
        }

        return $query->whereIn('center_id', $ids === [] ? [-1] : $ids);
    }

    public function assertCenter(User $user, int $centerId): Center
    {
        return $this->access->assertCanViewCenter($user, $centerId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addFunds(User $actor, array $data, ?UploadedFile $attachment = null): CenterWalletFundTransfer
    {
        abort_unless($actor->isAdmin(), 403, 'Only Finance can add funds to a center wallet.');

        $centerId = (int) ($data['center_id'] ?? 0);
        $center = $this->assertCenter($actor, $centerId);
        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount');
        $date = $this->date($data['payment_date'] ?? null, 'payment_date');
        $mode = $this->mode($data['payment_mode'] ?? null);
        $reference = $this->blank($data['payment_reference'] ?? null);
        $remarks = $this->blank($data['remarks'] ?? null);
        $key = $this->idempotencyKey($actor, $centerId, $amount, $date, $reference, $data['idempotency_key'] ?? null);

        return DB::transaction(function () use ($actor, $center, $centerId, $amount, $date, $mode, $reference, $remarks, $key, $attachment): CenterWalletFundTransfer {
            $existing = CenterWalletFundTransfer::query()->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing instanceof CenterWalletFundTransfer) {
                return $existing->load('transaction');
            }

            if ($reference !== null) {
                $duplicate = CenterWalletFundTransfer::query()
                    ->where('payment_reference', $reference)
                    ->lockForUpdate()
                    ->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'payment_reference' => 'This transaction reference has already been recorded.',
                    ]);
                }
            }

            $stored = $this->storeAttachment($attachment, 'wallets/'.$centerId.'/transfers');
            $manager = $this->notifier->managers($center)->first();
            $transfer = CenterWalletFundTransfer::query()->create([
                'center_id' => $centerId,
                'center_manager_id' => $manager?->id,
                'amount' => $amount,
                'payment_date' => $date,
                'payment_mode' => $mode,
                'payment_reference' => $reference,
                'attachment_disk' => $stored['disk'],
                'attachment_path' => $stored['path'],
                'attachment_name' => $stored['name'],
                'remarks' => $remarks,
                'status' => 'posted',
                'idempotency_key' => $key,
                'created_by' => $actor->id,
            ]);

            $transaction = $this->post([
                'center' => $center,
                'date' => $date,
                'type' => WalletTransactionType::FundTransfer,
                'entry' => WalletEntryType::Credit,
                'amount' => $amount,
                'particulars' => 'Petty Cash Fund Transfer',
                'reference' => $reference,
                'fund_transfer_id' => $transfer->id,
                'remarks' => $remarks,
                'created_by' => $actor->id,
                'approved_by' => $actor->id,
            ]);

            $this->notifier->notifyUsers(
                $this->notifier->managers($center),
                'wallet_funds_credited',
                'wallet_funds_credited:'.$transaction->id,
                'Funds credited to Center Wallet',
                $center->name.' received '.Money::inr($amount).' in the center wallet.',
                '/manager/wallet?center_id='.$centerId,
                ['center_id' => (string) $centerId, 'transaction_id' => (string) $transaction->id],
            );

            return $transfer->load('transaction');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestFundReturn(User $actor, array $data, ?UploadedFile $attachment = null): CenterWalletFundReturn
    {
        abort_unless($actor->isCenterManager(), 403, 'Only the Center Manager can submit a fund return.');

        $centerId = (int) ($data['center_id'] ?? 0);
        $center = $this->assertCenter($actor, $centerId);
        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount');
        $date = $this->date($data['return_date'] ?? null, 'return_date');
        $mode = $this->mode($data['payment_mode'] ?? null);

        return DB::transaction(function () use ($actor, $center, $centerId, $amount, $date, $mode, $data, $attachment): CenterWalletFundReturn {
            $this->assertReturnFits($centerId, $amount);
            $stored = $this->storeAttachment($attachment, 'wallets/'.$centerId.'/returns');
            $return = CenterWalletFundReturn::query()->create([
                'center_id' => $centerId,
                'requested_by' => $actor->id,
                'amount' => $amount,
                'return_date' => $date,
                'payment_mode' => $mode,
                'payment_reference' => $this->blank($data['payment_reference'] ?? null),
                'attachment_disk' => $stored['disk'],
                'attachment_path' => $stored['path'],
                'attachment_name' => $stored['name'],
                'remarks' => $this->blank($data['remarks'] ?? null),
                'status' => 'pending',
            ]);

            $admins = User::query()->where('is_active', true)->where('role', UserRole::Admin->value)->get();
            $this->notifier->notifyUsers(
                $admins,
                'wallet_fund_return_submitted',
                'wallet_fund_return_submitted:'.$return->id,
                'Fund return submitted',
                $center->name.' requested a petty cash return of '.Money::inr($amount).'.',
                '/director/wallets/returns',
                ['center_id' => (string) $centerId, 'fund_return_id' => (string) $return->id],
            );

            return $return;
        });
    }

    public function confirmFundReturn(User $actor, CenterWalletFundReturn $return): CenterWalletFundReturn
    {
        abort_unless($actor->isAdmin(), 403, 'Only Finance can confirm a fund return.');
        $this->assertCenter($actor, (int) $return->center_id);

        return DB::transaction(function () use ($actor, $return): CenterWalletFundReturn {
            $return = CenterWalletFundReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($return->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'This fund return has already been processed.',
                ]);
            }

            $center = Center::query()->findOrFail($return->center_id);
            $amount = Money::decimal($return->amount);
            $this->assertReturnFits((int) $center->id, $amount);
            $transaction = $this->post([
                'center' => $center,
                'date' => $return->return_date?->toDateString() ?? AttendanceCalendar::today()->toDateString(),
                'type' => WalletTransactionType::FundReturn,
                'entry' => WalletEntryType::Debit,
                'amount' => $amount,
                'particulars' => 'Fund Return',
                'reference' => $return->payment_reference,
                'fund_return_id' => $return->id,
                'remarks' => $return->remarks,
                'created_by' => $return->requested_by,
                'approved_by' => $actor->id,
            ]);

            $return->update([
                'status' => 'confirmed',
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            $this->notifier->notifyUsers(
                $this->notifier->managers($center),
                'wallet_fund_return_confirmed',
                'wallet_fund_return_confirmed:'.$return->id,
                'Fund return confirmed',
                Money::inr($amount).' was confirmed and deducted from the '.$center->name.' wallet.',
                '/manager/wallet?center_id='.$center->id,
                ['center_id' => (string) $center->id, 'transaction_id' => (string) $transaction->id],
            );

            return $return->fresh(['transaction']);
        });
    }

    public function rejectFundReturn(User $actor, CenterWalletFundReturn $return, string $remarks): CenterWalletFundReturn
    {
        abort_unless($actor->isAdmin(), 403, 'Only Finance can reject a fund return.');
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw ValidationException::withMessages(['remarks' => 'Rejection remarks are required.']);
        }

        return DB::transaction(function () use ($actor, $return, $remarks): CenterWalletFundReturn {
            $this->assertCenter($actor, (int) $return->center_id);
            $return = CenterWalletFundReturn::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            if ($return->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This fund return has already been processed.']);
            }
            $return->update([
                'status' => 'rejected',
                'remarks' => trim(($return->remarks ? $return->remarks."\n" : '').'Rejected: '.$remarks),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            return $return;
        });
    }

    public function assertCanAllocate(ExpenseClaim $claim): void
    {
        if ($claim->payment_type !== ExpensePaymentType::Wallet) {
            return;
        }

        $centerId = (int) $claim->center_id;
        $wallet = $this->lockWallet($centerId);
        $this->assertActive($wallet);
        $amount = Money::decimal($claim->total_amount);
        $available = Money::sub(Money::decimal($wallet->balance), $this->pendingAmount($centerId, (int) $claim->id));
        if (Money::compare($available, $amount) < 0) {
            throw ValidationException::withMessages([
                'amount' => 'Available balance after pending expenses is '.Money::inr($available).'. This wallet expense of '.Money::inr($amount).' would over-allocate the center wallet.',
            ]);
        }
    }

    public function settleExpense(User $actor, ExpenseClaim $claim, ?string $remarks = null, ?string $settledOn = null): CenterWalletTransaction
    {
        if ($claim->payment_type !== ExpensePaymentType::Wallet) {
            throw ValidationException::withMessages([
                'payment_type' => 'Only a center wallet expense can be settled from the wallet.',
            ]);
        }
        if ($claim->status === ExpenseClaimStatus::Rejected) {
            throw ValidationException::withMessages([
                'payment' => 'A rejected expense cannot be paid or settled.',
            ]);
        }

        $existing = CenterWalletTransaction::query()
            ->where('expense_id', $claim->id)
            ->lockForUpdate()
            ->first();
        if ($existing instanceof CenterWalletTransaction) {
            return $existing;
        }

        $center = Center::query()->findOrFail($claim->center_id);
        $amount = Money::decimal($claim->total_amount);
        $note = trim((string) $remarks);

        return $this->post([
            'center' => $center,
            'date' => $settledOn ?: AttendanceCalendar::today()->toDateString(),
            'type' => WalletTransactionType::ApprovedExpense,
            'entry' => WalletEntryType::Debit,
            'amount' => $amount,
            'particulars' => 'Approved Wallet Expense '.$claim->claim_number,
            'reference' => $claim->claim_number,
            'expense_id' => (int) $claim->id,
            'remarks' => $note !== '' ? $note : 'Settled by Finance Team for '.$claim->claim_number.'.',
            'created_by' => (int) $claim->created_by_user_id,
            'approved_by' => $actor->id,
            'insufficient' => 'Insufficient center wallet balance to settle this expense. Current balance is :balance. Add funds before settlement.',
        ]);
    }

    public function notifyExpenseSettled(ExpenseClaim $claim, CenterWalletTransaction $transaction): void
    {
        $claim->loadMissing('center');
        $center = $claim->center;
        if (! $center instanceof Center) {
            return;
        }

        $managers = $this->notifier->managers($center)
            ->reject(fn (User $user): bool => (int) $user->id === (int) $claim->created_by_user_id);
        $this->notifier->notifyUsers(
            $managers,
            'wallet_expense_settled',
            'wallet_expense_settled:'.$transaction->id,
            'Wallet expense deducted',
            $claim->claim_number.' of '.Money::inr($claim->total_amount).' was deducted from the '.$center->name.' wallet.',
            '/manager/wallet?center_id='.$center->id,
            ['center_id' => (string) $center->id, 'expense_id' => (string) $claim->id],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestReversal(User $actor, array $data): CenterWalletReversal
    {
        abort_unless($actor->isAdmin() || $actor->isDirector(), 403, 'Only a director or Finance can request a reversal.');
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reversal reason is required.']);
        }

        $transaction = CenterWalletTransaction::query()->findOrFail((int) ($data['transaction_id'] ?? 0));
        $this->assertCenter($actor, (int) $transaction->center_id);
        $this->assertReversible($transaction);

        return DB::transaction(function () use ($actor, $transaction, $reason): CenterWalletReversal {
            $existing = CenterWalletReversal::query()->where('transaction_id', $transaction->id)->lockForUpdate()->first();
            if ($existing instanceof CenterWalletReversal) {
                throw ValidationException::withMessages(['transaction_id' => 'This transaction already has a reversal request.']);
            }

            $authorized = $actor->isDirector();

            return CenterWalletReversal::query()->create([
                'center_id' => $transaction->center_id,
                'transaction_id' => $transaction->id,
                'kind' => 'reversal',
                'reason' => $reason,
                'status' => $authorized ? 'authorized' : 'pending_authorization',
                'requested_by' => $actor->id,
                'authorized_by' => $authorized ? $actor->id : null,
                'authorized_at' => $authorized ? now() : null,
            ]);
        });
    }

    public function authorizeReversal(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        abort_unless($actor->isDirector(), 403, 'A director must authorize a financial reversal.');

        return $this->authorizeRequest($actor, $reversal);
    }

    public function executeReversal(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        abort_unless($actor->isAdmin(), 403, 'Finance must execute a financial reversal.');

        return DB::transaction(function () use ($actor, $reversal): CenterWalletReversal {
            $reversal = $this->lockedAuthorized($actor, $reversal);
            $original = CenterWalletTransaction::query()->whereKey($reversal->transaction_id)->lockForUpdate()->firstOrFail();
            $this->assertReversible($original);
            $center = Center::query()->findOrFail($original->center_id);
            $entry = $original->entry_type === WalletEntryType::Credit ? WalletEntryType::Debit : WalletEntryType::Credit;
            $type = $original->entry_type === WalletEntryType::Credit
                ? WalletTransactionType::CreditReversal
                : WalletTransactionType::DebitReversal;

            $transaction = $this->post([
                'center' => $center,
                'date' => AttendanceCalendar::today()->toDateString(),
                'type' => $type,
                'entry' => $entry,
                'amount' => Money::decimal($original->amount),
                'particulars' => 'Reversal of '.$original->transaction_number,
                'reference' => $original->transaction_number,
                'reversal_of_transaction_id' => $original->id,
                'remarks' => $reversal->reason,
                'created_by' => $reversal->requested_by,
                'approved_by' => $reversal->authorized_by,
            ]);

            $reversal->update([
                'status' => 'executed',
                'executed_by' => $actor->id,
                'executed_at' => now(),
                'reversal_transaction_id' => $transaction->id,
            ]);

            $this->notifyReversal($center, $transaction, 'Transaction '.$original->transaction_number.' was reversed.');

            return $reversal->fresh('reversalTransaction');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestAdjustment(User $actor, array $data): CenterWalletReversal
    {
        abort_unless($actor->isAdmin() || $actor->isDirector(), 403, 'Only a director or Finance can request an adjustment.');
        $centerId = (int) ($data['center_id'] ?? 0);
        $center = $this->assertCenter($actor, $centerId);
        $amount = $this->positiveAmount($data['amount'] ?? null, 'amount');
        $entry = WalletEntryType::tryFrom((string) ($data['entry_type'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));
        if (! $entry instanceof WalletEntryType || $reason === '') {
            throw ValidationException::withMessages([
                'adjustment' => 'An adjustment needs a credit or debit direction and a reason.',
            ]);
        }

        $authorized = $actor->isDirector();

        return CenterWalletReversal::query()->create([
            'center_id' => $center->id,
            'kind' => 'adjustment',
            'entry_type' => $entry->value,
            'amount' => $amount,
            'transaction_date' => $this->date($data['transaction_date'] ?? AttendanceCalendar::today()->toDateString(), 'transaction_date'),
            'reason' => $reason,
            'status' => $authorized ? 'authorized' : 'pending_authorization',
            'requested_by' => $actor->id,
            'authorized_by' => $authorized ? $actor->id : null,
            'authorized_at' => $authorized ? now() : null,
        ]);
    }

    public function authorizeAdjustment(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        abort_unless($actor->isDirector(), 403, 'A director must authorize an adjustment.');
        abort_unless($reversal->kind === 'adjustment', 404);

        return $this->authorizeRequest($actor, $reversal);
    }

    public function executeAdjustment(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        abort_unless($actor->isAdmin(), 403, 'Finance must execute an adjustment.');
        abort_unless($reversal->kind === 'adjustment', 404);

        return DB::transaction(function () use ($actor, $reversal): CenterWalletReversal {
            $reversal = $this->lockedAuthorized($actor, $reversal);
            $center = Center::query()->findOrFail($reversal->center_id);
            $entry = WalletEntryType::from((string) $reversal->entry_type);
            $transaction = $this->post([
                'center' => $center,
                'date' => $reversal->transaction_date?->toDateString() ?? AttendanceCalendar::today()->toDateString(),
                'type' => WalletTransactionType::Adjustment,
                'entry' => $entry,
                'amount' => Money::decimal($reversal->amount),
                'particulars' => 'Authorized Adjustment',
                'reference' => 'ADJ-'.$reversal->id,
                'remarks' => $reversal->reason,
                'created_by' => $reversal->requested_by,
                'approved_by' => $reversal->authorized_by,
            ]);
            $reversal->update([
                'status' => 'executed',
                'executed_by' => $actor->id,
                'executed_at' => now(),
                'reversal_transaction_id' => $transaction->id,
            ]);
            $this->notifyReversal($center, $transaction, 'An authorized adjustment of '.Money::inr($reversal->amount).' was posted to '.$center->name.'.');

            return $reversal->fresh('reversalTransaction');
        });
    }

    public function setThreshold(User $actor, int $centerId, mixed $amount): CenterWallet
    {
        abort_unless($actor->isAdmin(), 403, 'Only Finance can set the low balance threshold.');
        $this->assertCenter($actor, $centerId);
        $decimal = Money::decimal($amount);
        if (Money::compare($decimal, '0') < 0) {
            throw ValidationException::withMessages(['low_balance_threshold' => 'The threshold cannot be negative.']);
        }

        return DB::transaction(function () use ($centerId, $decimal): CenterWallet {
            $wallet = $this->lockWallet($centerId);
            $wallet->low_balance_threshold = $decimal;
            $wallet->save();

            return $wallet;
        });
    }

    public function pendingAmount(int $centerId, ?int $exceptClaimId = null): string
    {
        $amounts = ExpenseClaim::query()
            ->where('center_id', $centerId)
            ->where('payment_type', ExpensePaymentType::Wallet->value)
            ->whereIn('status', [
                ExpenseClaimStatus::PendingCenterManager->value,
                ExpenseClaimStatus::PendingCenterCoordinator->value,
                ExpenseClaimStatus::PendingDirector->value,
                ExpenseClaimStatus::PendingFinal->value,
                ExpenseClaimStatus::NeedsResolution->value,
            ])
            ->when($exceptClaimId, fn (Builder $query): Builder => $query->where('id', '!=', $exceptClaimId))
            ->pluck('total_amount');

        $total = '0.00';
        foreach ($amounts as $amount) {
            $total = Money::add($total, $amount);
        }

        return $total;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(CenterWallet $wallet): array
    {
        $wallet->refresh();
        $walletId = (int) $wallet->id;

        $wallet->loadMissing(['center.scheme', 'center.primaryCenterManager', 'center.centerManagers']);
        $transactions = CenterWalletTransaction::query()->where('wallet_id', $walletId)->get();
        $credit = '0.00';
        $debit = '0.00';
        $received = '0.00';
        $approved = '0.00';
        $returned = '0.00';
        $lastDate = null;
        $lastFund = null;

        foreach ($transactions as $transaction) {
            $amount = Money::decimal($transaction->amount);
            if ($transaction->entry_type === WalletEntryType::Credit) {
                $credit = Money::add($credit, $amount);
            } else {
                $debit = Money::add($debit, $amount);
            }
            $date = $transaction->transaction_date?->toDateString();
            if ($date !== null && ($lastDate === null || $date > $lastDate)) {
                $lastDate = $date;
            }
            if ($transaction->transaction_type === WalletTransactionType::FundTransfer && $date !== null && ($lastFund === null || $date > $lastFund)) {
                $lastFund = $date;
            }
            if ($transaction->transaction_type === WalletTransactionType::FundTransfer) {
                $received = Money::add($received, $amount);
            }
            if ($transaction->transaction_type === WalletTransactionType::ApprovedExpense) {
                $approved = Money::add($approved, $amount);
            }
            if ($transaction->transaction_type === WalletTransactionType::FundReturn) {
                $returned = Money::add($returned, $amount);
            }
        }

        $balance = Money::decimal($wallet->balance);
        $pending = $this->pendingAmount((int) $wallet->center_id);
        $center = $wallet->center;
        $managers = $center instanceof Center ? $this->notifier->managers($center) : collect();
        $manager = $managers->first();

        return [
            'wallet_id' => $walletId,
            'center_id' => (int) $wallet->center_id,
            'center_name' => $center?->name,
            'center_code' => $center?->code,
            'project_name' => $center?->scheme?->name,
            'scheme_id' => $center?->scheme_id,
            'center_manager_id' => $manager?->id,
            'center_manager_name' => $managers->pluck('name')->filter()->unique()->implode(', ') ?: null,
            'status' => $wallet->status,
            'opening_balance' => Money::decimal($wallet->opening_balance),
            'total_funds_received' => $received,
            'total_approved_expenses' => $approved,
            'total_funds_returned' => $returned,
            'total_credit' => $credit,
            'total_debit' => $debit,
            'current_balance' => $balance,
            'pending_expenses' => $pending,
            'available_balance' => Money::sub($balance, $pending),
            'last_transaction_date' => $lastDate,
            'last_fund_received_date' => $lastFund,
            'low_balance_threshold' => Money::decimal($wallet->low_balance_threshold),
            'low_balance' => Money::compare($wallet->low_balance_threshold, '0') > 0
                && Money::compare($balance, $wallet->low_balance_threshold) < 0,
            'reconciled' => Money::compare($balance, Money::sub($credit, $debit)) === 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $user, ?int $centerId = null): array
    {
        if ($centerId !== null) {
            $this->assertCenter($user, $centerId);
            $this->ensureForCenter($centerId);
        } else {
            $visibleIds = $this->access->visibleCenterIds($user);
            if ($visibleIds !== null) {
                $activeIds = Center::query()
                    ->whereIn('id', $visibleIds === [] ? [-1] : $visibleIds)
                    ->where('is_active', true)
                    ->pluck('id');
                foreach ($activeIds as $id) {
                    $this->ensureForCenter((int) $id);
                }
            }
        }

        $query = $this->visibleQuery($user);
        if ($centerId !== null) {
            $query->where('center_id', $centerId);
        }

        $wallets = $query->orderBy('center_id')->get();
        $totals = [
            'opening_balance' => '0.00',
            'current_balance' => '0.00',
            'total_credit' => '0.00',
            'total_debit' => '0.00',
            'pending_expenses' => '0.00',
            'available_balance' => '0.00',
            'total_funds_received' => '0.00',
            'total_approved_expenses' => '0.00',
            'total_funds_returned' => '0.00',
        ];
        $rows = [];
        $low = 0;
        foreach ($wallets as $wallet) {
            $center = $wallet->center;
            if ($center instanceof Center && ! $center->is_active) {
                continue;
            }

            $summary = $this->summary($wallet);
            foreach (array_keys($totals) as $key) {
                $totals[$key] = Money::add($totals[$key], $summary[$key]);
            }
            if ($summary['low_balance']) {
                $low++;
            }
            $rows[] = $summary;
        }

        $single = count($rows) === 1 ? $rows[0] : null;

        return $totals + [
            'scope' => $centerId !== null || count($rows) === 1 ? 'center' : 'organization',
            'center_count' => count($rows),
            'low_balance_centers' => $low,
            'last_fund_received_date' => $single['last_fund_received_date'] ?? null,
            'center' => $single,
            'centers' => $rows,
            'recent_transactions' => $single === null ? [] : $this->recentTransactions((int) $single['center_id']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function expensePreview(ExpenseClaim $claim): array
    {
        $wallet = $this->ensureForCenter((int) $claim->center_id);
        $summary = $this->summary($wallet);
        $amount = Money::decimal($claim->total_amount);
        $already = $claim->wallet_transaction_id !== null
            || CenterWalletTransaction::query()->where('expense_id', $claim->id)->exists();
        $expected = $already
            ? $summary['current_balance']
            : Money::sub($summary['current_balance'], $amount);

        return [
            'current_balance' => $summary['current_balance'],
            'pending_expenses' => $summary['pending_expenses'],
            'available_balance' => $summary['available_balance'],
            'expense_amount' => $amount,
            'expected_balance_after_approval' => $expected,
            'settlement_amount' => $already ? '0.00' : $amount,
            'balance_after_settlement' => $expected,
            'already_debited' => $already,
            'sufficient' => $already || Money::compare($summary['current_balance'], $amount) >= 0,
            'confirmation' => $already
                ? 'This expense was already deducted from the Center Wallet. Confirming settlement will not debit the wallet again.'
                : 'Settling this expense will deduct the approved amount from the Center Wallet once. No separate Finance payment will be recorded.',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function ledger(User $user, int $centerId, array $filters = []): array
    {
        $center = $this->assertCenter($user, $centerId)->loadMissing('scheme');
        $wallet = $this->ensureForCenter($center);
        [$from, $to, $year] = $this->period($filters);
        $opening = $this->movement(
            CenterWalletTransaction::query()
                ->where('center_id', $centerId)
                ->whereDate('transaction_date', '<', $from)
                ->orderBy('transaction_date')
                ->orderBy('id')
                ->get(),
        );

        $query = CenterWalletTransaction::query()
            ->with(['expense.items', 'expense.center', 'expense.approvals', 'fundTransfer', 'fundReturn', 'center', 'createdBy', 'approvedBy'])
            ->where('center_id', $centerId)
            ->whereDate('transaction_date', '>=', $from)
            ->whereDate('transaction_date', '<=', $to)
            ->orderBy('transaction_date')
            ->orderBy('id');

        $type = $this->blank($filters['transaction_type'] ?? null);
        $entry = $this->blank($filters['entry_type'] ?? null);
        $reference = $this->blank($filters['reference'] ?? null);
        if ($type !== null && WalletTransactionType::tryFrom($type) instanceof WalletTransactionType) {
            $query->where('transaction_type', $type);
        }
        if ($entry !== null && WalletEntryType::tryFrom($entry) instanceof WalletEntryType) {
            $query->where('entry_type', $entry);
        }
        if ($reference !== null) {
            $like = '%'.addcslashes($reference, '%_\\').'%';
            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('transaction_number', 'like', $like)
                    ->orWhere('external_reference', 'like', $like)
                    ->orWhere('particulars', 'like', $like);
            });
        }

        $running = $opening['net'];
        $credit = '0.00';
        $debit = '0.00';
        $rows = [[
            'sr' => 0,
            'id' => null,
            'date' => $from,
            'transaction_number' => '',
            'particulars' => 'Opening Balance',
            'reference' => '',
            'credit' => '',
            'debit' => '',
            'running_balance' => $opening['net'],
            'entry_type' => null,
            'transaction_type' => WalletTransactionType::OpeningBalance->value,
            'transaction_type_label' => WalletTransactionType::OpeningBalance->label(),
            'remarks' => null,
            'claim' => '',
            'center' => $center->name,
            'expense_type' => '',
            'category' => '',
            'display_date' => '',
            'description' => 'Opening Balance',
            'posting_date' => $from,
        ]];
        $sr = 0;
        foreach ($query->get() as $transaction) {
            $sr++;
            $amount = Money::decimal($transaction->amount);
            $isCredit = $transaction->entry_type === WalletEntryType::Credit;
            if ($isCredit) {
                $credit = Money::add($credit, $amount);
                $running = Money::add($running, $amount);
            } else {
                $debit = Money::add($debit, $amount);
                $running = Money::sub($running, $amount);
            }
            $rows[] = $this->ledgerRow($transaction, $sr, $isCredit ? $amount : '', $isCredit ? '' : $amount, $running);
        }

        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(10, (int) ($filters['per_page'] ?? 50)));
        $total = count($rows);
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);
        $managers = $this->notifier->managers($center);

        return [
            'company' => config('brand.product_name'),
            'project_name' => $center->scheme?->name,
            'center_id' => $center->id,
            'center_name' => $center->name,
            'center_code' => $center->code,
            'center_manager_name' => $managers->pluck('name')->filter()->unique()->implode(', ') ?: null,
            'financial_year' => $year.'-'.substr((string) ($year + 1), -2),
            'from_date' => $from,
            'to_date' => $to,
            'opening_balance' => $opening['net'],
            'total_credit' => $credit,
            'total_debit' => $debit,
            'closing_balance' => $running,
            'wallet_balance' => Money::decimal($wallet->balance),
            'rows' => ($filters['paginate'] ?? true) ? $slice : $rows,
            'all_rows' => $rows,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => (int) max(1, ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function presentTransaction(User $user, CenterWalletTransaction $transaction): array
    {
        $this->assertCenter($user, (int) $transaction->center_id);
        $transaction->loadMissing(['expense.items', 'expense.approvals', 'expense.payment', 'fundTransfer', 'fundReturn', 'createdBy', 'approvedBy', 'reverses']);
        $row = $this->ledgerRow($transaction, 0, '', '', Money::decimal($transaction->balance_after));
        $expense = $transaction->expense;

        return $row + [
            'balance_before' => Money::decimal($transaction->balance_before),
            'balance_after' => Money::decimal($transaction->balance_after),
            'created_by' => $transaction->createdBy?->name,
            'approved_by' => $transaction->approvedBy?->name,
            'reversal_of' => $transaction->reverses?->transaction_number,
            'attachment' => $this->attachmentPayload($transaction),
            'expense' => $expense === null ? null : [
                'id' => $expense->id,
                'claim_number' => $expense->claim_number,
                'status' => $expense->status?->value,
                'status_label' => $expense->displayStatus(),
                'total_amount' => Money::decimal($expense->total_amount),
                'payment_type' => $expense->payment_type?->value,
                'approvals' => $expense->approvals->map(fn ($approval): array => [
                    'level' => $approval->level,
                    'action' => $approval->action,
                    'approver_name' => $approval->approver_name,
                    'role' => $approval->role,
                    'remarks' => $approval->remarks,
                    'created_at' => $approval->created_at?->toDateTimeString(),
                ])->all(),
                'items' => $expense->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'description' => $item->description,
                    'amount' => Money::decimal($item->amount),
                    'has_receipt' => $item->hasReceipt(),
                ])->all(),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentTransactions(int $centerId, int $limit = 8): array
    {
        return CenterWalletTransaction::query()
            ->where('center_id', $centerId)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (CenterWalletTransaction $transaction): array {
                $credit = $transaction->entry_type === WalletEntryType::Credit;
                $amount = Money::decimal($transaction->amount);

                return $this->ledgerRow($transaction, 0, $credit ? $amount : '', $credit ? '' : $amount, Money::decimal($transaction->balance_after));
            })
            ->all();
    }

    public function balanceForSubmission(User $user, ?int $centerId): array
    {
        if ($user->isEmployeeUser()) {
            $employee = $user->employee;
            $center = $employee?->assignedCenters()->orderByDesc('employee_center_assignments.id')->first()
                ?? $employee?->center;
            if (! $center instanceof Center) {
                throw ValidationException::withMessages(['center' => 'This account is not assigned to a center.']);
            }
            $centerId = (int) $center->id;
        }

        if ($centerId === null) {
            throw ValidationException::withMessages(['center_id' => 'Choose a center.']);
        }

        $this->assertCenter($user, $centerId);

        return $this->summary($this->ensureForCenter($centerId));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function post(array $entry): CenterWalletTransaction
    {
        /** @var Center $center */
        $center = $entry['center'];
        $wallet = $this->lockWallet((int) $center->id);
        $this->assertActive($wallet);
        $existing = $this->existingPost($entry);
        if ($existing instanceof CenterWalletTransaction) {
            return $existing;
        }

        $amount = Money::decimal($entry['amount']);
        if (! Money::isPositive($amount)) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        $before = Money::decimal($wallet->balance);
        /** @var WalletEntryType $direction */
        $direction = $entry['entry'];
        $after = $direction === WalletEntryType::Credit
            ? Money::add($before, $amount)
            : Money::sub($before, $amount);
        if (Money::compare($after, '0') < 0) {
            $message = str_replace(':balance', Money::inr($before), (string) ($entry['insufficient'] ?? 'Insufficient center wallet balance. Current balance is :balance.'));
            throw ValidationException::withMessages(['amount' => $message]);
        }

        try {
            $transaction = CenterWalletTransaction::query()->create([
                'wallet_id' => $wallet->id,
                'center_id' => $center->id,
                'transaction_number' => $this->nextNumber($center),
                'transaction_date' => $entry['date'],
                'transaction_type' => $entry['type'],
                'entry_type' => $direction,
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'particulars' => $entry['particulars'],
                'external_reference' => $entry['reference'] ?? null,
                'expense_id' => $entry['expense_id'] ?? null,
                'fund_transfer_id' => $entry['fund_transfer_id'] ?? null,
                'fund_return_id' => $entry['fund_return_id'] ?? null,
                'reversal_of_transaction_id' => $entry['reversal_of_transaction_id'] ?? null,
                'remarks' => $entry['remarks'] ?? null,
                'created_by' => $entry['created_by'] ?? null,
                'approved_by' => $entry['approved_by'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            $existing = $this->existingPost($entry);
            if ($existing instanceof CenterWalletTransaction) {
                return $existing;
            }

            throw ValidationException::withMessages([
                'transaction' => 'This wallet transaction was already posted.',
            ]);
        }

        WalletLedger::allow(function () use ($wallet, $after): void {
            $wallet->balance = $after;
            $wallet->save();
        });
        $this->assertReconciled($wallet->fresh());
        $this->notifyLowBalance($center, $wallet->fresh(), $before, $after, $transaction);

        return $transaction;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function existingPost(array $entry): ?CenterWalletTransaction
    {
        foreach (['expense_id', 'fund_transfer_id', 'fund_return_id', 'reversal_of_transaction_id'] as $column) {
            if (empty($entry[$column])) {
                continue;
            }
            $found = CenterWalletTransaction::query()->where($column, $entry[$column])->lockForUpdate()->first();
            if ($found instanceof CenterWalletTransaction) {
                return $found;
            }
        }

        return null;
    }

    private function assertReconciled(CenterWallet $wallet): void
    {
        $ledger = Money::sub(
            $this->sum($wallet->id, WalletEntryType::Credit),
            $this->sum($wallet->id, WalletEntryType::Debit),
        );
        if (Money::compare($ledger, $wallet->balance) !== 0) {
            throw new RuntimeException('Wallet balance does not match the ledger.');
        }
    }

    private function sum(int $walletId, WalletEntryType $entry): string
    {
        $total = '0.00';
        $amounts = CenterWalletTransaction::query()
            ->where('wallet_id', $walletId)
            ->where('entry_type', $entry->value)
            ->pluck('amount');
        foreach ($amounts as $amount) {
            $total = Money::add($total, $amount);
        }

        return $total;
    }

    /**
     * Demo-center alerts stay with play review accounts.
     *
     * @param  iterable<User>  $users
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function playReviewAudience(Center $center, iterable $users): \Illuminate\Support\Collection
    {
        $audience = collect($users);
        if (! $center->is_play_review) {
            return $audience;
        }

        return $audience
            ->filter(fn (User $user): bool => (bool) $user->is_play_review)
            ->values();
    }

    private function notifyLowBalance(Center $center, CenterWallet $wallet, string $before, string $after, CenterWalletTransaction $transaction): void
    {
        $threshold = Money::decimal($wallet->low_balance_threshold);
        if (Money::compare($threshold, '0') <= 0) {
            return;
        }
        if (Money::compare($before, $threshold) < 0 || Money::compare($after, $threshold) >= 0) {
            return;
        }

        $body = $center->name.' wallet balance is '.Money::inr($after).', below the '.Money::inr($threshold).' threshold.';
        $extra = ['center_id' => (string) $center->id];
        $this->notifier->notifyUsers(
            $this->playReviewAudience($center, $this->notifier->managers($center)),
            'wallet_low_balance',
            'wallet_low_balance:'.$transaction->id,
            'Low wallet balance',
            $body,
            '/manager/wallet?center_id='.$center->id,
            $extra,
        );
        $center->loadMissing(['coordinators', 'directors']);
        $admins = $center->is_play_review
            ? collect()
            : User::query()->where('is_active', true)->where('role', UserRole::Admin->value)->get();
        $this->notifier->notifyUsers(
            $this->playReviewAudience($center, $center->coordinators->where('is_active', true)
                ->merge($center->directors->where('is_active', true))
                ->merge($admins)),
            'wallet_low_balance',
            'wallet_low_balance:'.$transaction->id,
            'Low wallet balance',
            $body,
            '/director/wallets/'.$center->id,
            $extra,
        );
    }

    private function notifyReversal(Center $center, CenterWalletTransaction $transaction, string $body): void
    {
        $extra = ['center_id' => (string) $center->id, 'transaction_id' => (string) $transaction->id];
        $this->notifier->notifyUsers(
            $this->playReviewAudience($center, $this->notifier->managers($center)),
            'wallet_reversal',
            'wallet_reversal:'.$transaction->id,
            'Wallet transaction reversed',
            $body,
            '/manager/wallet?center_id='.$center->id,
            $extra,
        );
        $center->loadMissing(['coordinators', 'directors']);
        $admins = $center->is_play_review
            ? collect()
            : User::query()->where('is_active', true)->where('role', UserRole::Admin->value)->get();
        $this->notifier->notifyUsers(
            $this->playReviewAudience($center, $center->coordinators->where('is_active', true)
                ->merge($center->directors->where('is_active', true))
                ->merge($admins)),
            'wallet_reversal',
            'wallet_reversal:'.$transaction->id,
            'Wallet transaction reversed',
            $body,
            '/director/wallets/'.$center->id,
            $extra,
        );
    }

    private function assertReturnFits(int $centerId, string $amount): void
    {
        $wallet = $this->lockWallet($centerId);
        $this->assertActive($wallet);
        $available = Money::sub(Money::decimal($wallet->balance), $this->pendingAmount($centerId));
        if (Money::compare($amount, $available) > 0) {
            throw ValidationException::withMessages([
                'amount' => 'The return cannot exceed the available wallet balance of '.Money::inr($available).'.',
            ]);
        }
    }

    private function assertActive(CenterWallet $wallet): void
    {
        if ($wallet->status !== 'active') {
            throw ValidationException::withMessages(['wallet' => 'This center wallet is not active.']);
        }
    }

    private function assertReversible(CenterWalletTransaction $transaction): void
    {
        if (in_array($transaction->transaction_type, [WalletTransactionType::CreditReversal, WalletTransactionType::DebitReversal], true)) {
            throw ValidationException::withMessages(['transaction_id' => 'A reversal cannot be reversed. Post an authorized adjustment instead.']);
        }
        if (CenterWalletTransaction::query()->where('reversal_of_transaction_id', $transaction->id)->exists()) {
            throw ValidationException::withMessages(['transaction_id' => 'This transaction has already been reversed.']);
        }
    }

    private function authorizeRequest(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        $this->assertCenter($actor, (int) $reversal->center_id);

        return DB::transaction(function () use ($actor, $reversal): CenterWalletReversal {
            $reversal = CenterWalletReversal::query()->whereKey($reversal->id)->lockForUpdate()->firstOrFail();
            if ($reversal->status !== 'pending_authorization') {
                throw ValidationException::withMessages(['status' => 'This request is not waiting for director authorization.']);
            }
            if ((int) $reversal->requested_by === (int) $actor->id) {
                throw ValidationException::withMessages(['status' => 'The director who executes Finance work cannot authorize their own request.']);
            }
            $reversal->update([
                'status' => 'authorized',
                'authorized_by' => $actor->id,
                'authorized_at' => now(),
            ]);

            return $reversal;
        });
    }

    private function lockedAuthorized(User $actor, CenterWalletReversal $reversal): CenterWalletReversal
    {
        $this->assertCenter($actor, (int) $reversal->center_id);
        $reversal = CenterWalletReversal::query()->whereKey($reversal->id)->lockForUpdate()->firstOrFail();
        if ($reversal->status !== 'authorized' || $reversal->authorized_by === null) {
            throw ValidationException::withMessages(['status' => 'Director authorization is required before Finance can post this entry.']);
        }
        if ((int) $reversal->authorized_by === (int) $actor->id) {
            throw ValidationException::withMessages(['status' => 'The director who authorized this entry cannot execute it.']);
        }

        return $reversal;
    }

    private function nextNumber(Center $center): string
    {
        $prefix = 'WTX-'.$center->code.'-'.AttendanceCalendar::today()->format('Y').'-';
        $latest = CenterWalletTransaction::query()
            ->where('center_id', $center->id)
            ->where('transaction_number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('transaction_number');
        $sequence = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches)) {
            $sequence = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, CenterWalletTransaction>  $transactions
     * @return array{credit: string, debit: string, net: string}
     */
    private function movement(Collection $transactions): array
    {
        $credit = '0.00';
        $debit = '0.00';
        foreach ($transactions as $transaction) {
            if ($transaction->entry_type === WalletEntryType::Credit) {
                $credit = Money::add($credit, $transaction->amount);
            } else {
                $debit = Money::add($debit, $transaction->amount);
            }
        }

        return [
            'credit' => $credit,
            'debit' => $debit,
            'net' => Money::sub($credit, $debit),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ledgerRow(CenterWalletTransaction $transaction, int $sr, string $credit, string $debit, string $running): array
    {
        $transaction->loadMissing(['expense.items', 'expense.center', 'fundTransfer', 'fundReturn', 'center']);
        $display = $this->ledgerDisplay($transaction);

        return [
            'sr' => $sr,
            'id' => $transaction->id,
            'date' => $transaction->transaction_date?->toDateString(),
            'transaction_number' => $transaction->transaction_number,
            'particulars' => $transaction->particulars,
            'reference' => $transaction->external_reference,
            'credit' => $credit,
            'debit' => $debit,
            'running_balance' => $running,
            'entry_type' => $transaction->entry_type?->value,
            'transaction_type' => $transaction->transaction_type?->value,
            'transaction_type_label' => $transaction->transaction_type?->label(),
            'remarks' => $transaction->remarks,
            'expense_id' => $transaction->expense_id,
            'amount' => Money::decimal($transaction->amount),
            'claim' => $display['claim'],
            'center' => $display['center'],
            'expense_type' => $display['expense_type'],
            'category' => $display['category'],
            'display_date' => $display['display_date'],
            'description' => $display['description'],
            'posting_date' => $transaction->transaction_date?->toDateString(),
        ];
    }

    /**
     * @return array{claim: string, center: string, expense_type: string, category: string, display_date: string, description: string}
     */
    private function ledgerDisplay(CenterWalletTransaction $transaction): array
    {
        $centerName = (string) ($transaction->expense?->center?->name ?: $transaction->center?->name ?: '');
        $postingDate = $transaction->transaction_date?->format('d-m-Y') ?? '';

        if ($transaction->transaction_type === WalletTransactionType::ApprovedExpense && $transaction->expense instanceof ExpenseClaim) {
            $claim = $transaction->expense;
            $items = $claim->items;

            return [
                'claim' => $claim->claimNumber(),
                'center' => $centerName,
                'expense_type' => $this->joinedLabels($items->map(fn (ExpenseItem $item): string => $item->expense_classification?->label() ?? '')->all()),
                'category' => $this->joinedLabels($items->map(fn (ExpenseItem $item): string => $this->expenseItemCategoryLabel($item))->all()),
                'display_date' => $this->joinedLabels($items->map(fn (ExpenseItem $item): string => $item->expense_date?->format('d-m-Y') ?? '')->all()),
                'description' => $this->joinedLabels($items->map(fn (ExpenseItem $item): string => trim((string) $item->description))->all(), '; '),
            ];
        }

        if ($transaction->transaction_type === WalletTransactionType::FundTransfer) {
            $transfer = $transaction->fundTransfer;

            return [
                'claim' => (string) ($transfer?->payment_reference ?: $transaction->external_reference ?: ''),
                'center' => $centerName,
                'expense_type' => '',
                'category' => '',
                'display_date' => $transfer?->payment_date?->format('d-m-Y') ?: $postingDate,
                'description' => trim((string) ($transaction->particulars ?: 'Petty Cash Fund Transfer')) ?: 'Petty Cash Fund Transfer',
            ];
        }

        $description = trim((string) ($transaction->remarks ?: $transaction->particulars ?: $transaction->transaction_type?->label() ?: ''));
        if (str_starts_with($description, 'Approved Wallet Expense')) {
            $description = (string) ($transaction->transaction_type?->label() ?: $description);
        }

        return [
            'claim' => (string) ($transaction->external_reference ?: ''),
            'center' => $centerName,
            'expense_type' => '',
            'category' => '',
            'display_date' => $postingDate,
            'description' => $description,
        ];
    }

    /**
     * @param  list<string>  $values
     */
    private function joinedLabels(array $values, string $separator = ', '): string
    {
        $unique = [];
        foreach ($values as $value) {
            $text = trim($value);
            if ($text !== '' && $text !== '—' && ! in_array($text, $unique, true)) {
                $unique[] = $text;
            }
        }

        return $unique === [] ? '' : implode($separator, $unique);
    }

    private function expenseItemCategoryLabel(ExpenseItem $item): string
    {
        if ($item->type instanceof ExpenseType || $item->type instanceof CenterExpenseCategory) {
            return $item->type->label();
        }

        $code = (string) ($item->getRawOriginal('type') ?? '');
        if ($code === '') {
            return '';
        }

        $catalog = ExpenseCategoryCatalog::query()->where('code', $code)->value('label');

        return $catalog ?: (ExpenseType::tryFrom($code)?->label() ?? CenterExpenseCategory::tryFrom($code)?->label() ?? $code);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string, 2: int}
     */
    private function period(array $filters): array
    {
        $today = AttendanceCalendar::today();
        $year = isset($filters['financial_year']) && $filters['financial_year'] !== ''
            ? (int) $filters['financial_year']
            : ($today->month >= 4 ? (int) $today->year : (int) $today->year - 1);
        $from = $this->blank($filters['from'] ?? null) ?? sprintf('%04d-04-01', $year);
        $to = $this->blank($filters['to'] ?? null) ?? sprintf('%04d-03-31', $year + 1);
        if ($from > $to) {
            throw ValidationException::withMessages(['from' => 'The from date must be on or before the to date.']);
        }

        return [$from, $to, $year];
    }

    /**
     * @return array{disk: ?string, path: ?string, name: ?string}
     */
    private function storeAttachment(?UploadedFile $file, string $directory): array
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
            'path' => $file->store($directory, 'local'),
            'name' => $file->getClientOriginalName(),
        ];
    }

    /**
     * @return array{kind: string, id: int, name: ?string}|null
     */
    private function attachmentPayload(CenterWalletTransaction $transaction): ?array
    {
        $transaction->loadMissing(['fundTransfer', 'fundReturn']);
        $source = $transaction->fundTransfer ?? $transaction->fundReturn;
        if ($source === null || blank($source->attachment_path)) {
            return null;
        }

        return [
            'kind' => $transaction->fundTransfer !== null ? 'transfer' : 'return',
            'id' => (int) $source->id,
            'name' => $source->attachment_name,
        ];
    }

    private function positiveAmount(mixed $amount, string $field): string
    {
        try {
            $decimal = Money::decimal(is_string($amount) || is_int($amount) || is_float($amount) ? $amount : null);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'Enter a valid amount.']);
        }

        if (! Money::isPositive($decimal)) {
            throw ValidationException::withMessages([$field => 'Amount must be greater than zero.']);
        }

        return $decimal;
    }

    private function date(mixed $value, string $field): string
    {
        $date = $this->blank($value);
        if ($date === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw ValidationException::withMessages([$field => 'Enter a valid date.']);
        }
        if ($date > AttendanceCalendar::today()->toDateString()) {
            throw ValidationException::withMessages([$field => 'The date cannot be in the future.']);
        }

        return $date;
    }

    private function mode(mixed $value): string
    {
        $mode = (string) $value;
        if (! in_array($mode, ['cash', 'bank_transfer', 'upi', 'cheque', 'other'], true)) {
            throw ValidationException::withMessages(['payment_mode' => 'Choose a valid payment mode.']);
        }

        return $mode;
    }

    private function blank(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private function idempotencyKey(User $actor, int $centerId, string $amount, string $date, ?string $reference, mixed $provided): string
    {
        $key = trim((string) ($provided ?? ''));
        if ($key !== '') {
            return substr($key, 0, 80);
        }

        return substr(hash('sha256', implode('|', [
            $actor->id,
            $centerId,
            $amount,
            $date,
            $reference ?? '',
            AttendanceCalendar::now()->format('YmdHi'),
        ])), 0, 80);
    }
}
