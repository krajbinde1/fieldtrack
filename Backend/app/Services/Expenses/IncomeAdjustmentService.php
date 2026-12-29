<?php

namespace App\Services\Expenses;

use App\Enums\CenterIncomeStatus;
use App\Models\CenterIncome;
use App\Models\ExpenseClaim;
use App\Models\IncomeAdjustment;
use App\Models\IncomeAdjustmentLine;
use App\Models\IncomeAdjustmentReversal;
use App\Models\User;
use App\Services\Finance\CenterIncomeAttachmentService;
use App\Support\AttendanceCalendar;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class IncomeAdjustmentService
{
    public function __construct(
        private readonly ExpenseInterestCalculator $calculator,
        private readonly ExpenseInterestAccess $access,
        private readonly CenterIncomeAttachmentService $attachments,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<UploadedFile>  $documents
     * @return array<string, mixed>
     */
    public function recordIncome(User $user, array $payload, array $documents = []): array
    {
        abort_unless($this->access->canRecord($user), 403);
        $centerId = (int) ($payload['center_id'] ?? 0);
        $this->access->assertCenter($user, $centerId);
        $amount = $this->money($payload['amount'] ?? null, 'amount');
        $date = $this->date($payload['income_date'] ?? null, 'income_date');
        $source = trim((string) ($payload['source'] ?? $payload['category'] ?? ''));
        if ($source === '') {
            throw ValidationException::withMessages(['source' => 'Enter the income source.']);
        }
        $reference = $this->nullable($payload['reference'] ?? $payload['payment_reference'] ?? null);
        $remarks = $this->nullable($payload['remarks'] ?? $payload['description'] ?? null);
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return DB::transaction(function () use ($user, $centerId, $amount, $date, $source, $reference, $remarks, $key, $documents): array {
            if ($key !== null) {
                $existing = CenterIncome::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof CenterIncome) {
                    return $this->incomePayload($existing);
                }
            }
            $this->assertNotDuplicate($centerId, $amount, $date, $source, $reference);
            try {
                $income = CenterIncome::query()->create([
                    'center_id' => $centerId,
                    'amount' => $amount,
                    'income_date' => $date,
                    'category' => $source,
                    'reference' => $reference,
                    'description' => $remarks,
                    'status' => CenterIncomeStatus::Verified->value,
                    'documents' => null,
                    'created_by_user_id' => $user->id,
                    'idempotency_key' => $key,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $existing = $key !== null ? CenterIncome::query()->where('idempotency_key', $key)->first() : null;
                if ($existing instanceof CenterIncome) {
                    return $this->incomePayload($existing);
                }
                throw $exception;
            }
            $stored = $this->attachments->storeMany($income, $documents);
            if ($stored !== []) {
                $income->update(['documents' => $stored]);
            }

            app(\App\Services\Budget\CenterBudgetService::class)->postIncomeIfActive($income->refresh(), $user);

            return $this->incomePayload($income->refresh());
        }, 3);
    }

    /**
     * @return array<string, mixed>
     */
    public function incomeSummary(User $user, ?int $centerId = null, ?string $asOf = null, ?string $from = null, ?string $to = null): array
    {
        abort_unless($this->access->canView($user), 403);
        $asOfDate = $this->calculator->businessDate($asOf);
        $centerIds = $this->scopedCenters($user, $centerId);
        $incomes = CenterIncome::query()
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->where('status', CenterIncomeStatus::Verified)
            ->whereDate('income_date', '<=', $asOfDate)
            ->when($from, fn ($query) => $query->whereDate('income_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('income_date', '<=', $to))
            ->orderByDesc('income_date')
            ->orderByDesc('id')
            ->get();
        $received = '0.00';
        $adjusted = '0.00';
        $rows = [];
        foreach ($incomes as $income) {
            $used = $this->adjustedAmount($income, $asOfDate);
            $received = Money::add($received, Money::decimal($income->amount));
            $adjusted = Money::add($adjusted, $used);
            $rows[] = $this->incomePayload($income, $asOfDate);
        }

        return [
            'total_income_received' => $received,
            'total_adjusted_income' => $adjusted,
            'available_unadjusted_income' => Money::sub($received, $adjusted),
            'receipts' => $rows,
            'as_of' => $asOfDate,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function eligibleExpenses(User $user, int $centerId, ?string $asOf = null): array
    {
        $this->access->assertCenter($user, $centerId);
        $asOfDate = $this->calculator->businessDate($asOf);

        return ExpenseClaim::query()
            ->with(['payment', 'items', 'center'])
            ->where('center_id', $centerId)
            ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
            ->whereNotNull('paid_date_verified_at')
            ->whereNotNull('actual_paid_date')
            ->whereDate('actual_paid_date', '<=', $asOfDate)
            ->orderBy('actual_paid_date')
            ->orderBy('id')
            ->get()
            ->map(function (ExpenseClaim $claim) use ($asOfDate): array {
                $statement = $this->calculator->statement($claim, $asOfDate);

                return $statement + [
                    'previously_adjusted' => $statement['adjusted_principal'],
                    'remaining_active_principal' => $statement['active_principal'],
                ];
            })
            ->filter(fn (array $row): bool => Money::isPositive($row['remaining_active_principal']))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function preview(User $user, array $payload): array
    {
        abort_unless($this->access->canRecord($user) || $this->access->canView($user), 403);
        $this->assertExpenseInterestAdjustmentsAllowed($payload['effective_date'] ?? null);
        $centerId = (int) ($payload['center_id'] ?? 0);
        $this->access->assertCenter($user, $centerId);
        $income = $this->incomeForCenter((int) ($payload['income_id'] ?? 0), $centerId);
        $effective = $this->effectiveDate($payload['effective_date'] ?? $income->income_date?->toDateString(), $income);
        $mode = (string) ($payload['mode'] ?? 'manual');
        $lines = $mode === 'auto' && empty($payload['lines'])
            ? $this->fifo($user, $centerId, $income, $effective, $this->money($payload['total_amount'] ?? null, 'total_amount'))
            : $this->normalizeLines($payload['lines'] ?? []);
        $this->assertAllocation($user, $centerId, $income, $effective, $lines, false);

        return $this->previewPayload($user, $centerId, $income, $effective, $mode, $lines);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function confirm(User $user, array $payload): array
    {
        abort_unless($this->access->canRecord($user), 403);
        $this->assertExpenseInterestAdjustmentsAllowed($payload['effective_date'] ?? null);
        $centerId = (int) ($payload['center_id'] ?? 0);
        $this->access->assertCenter($user, $centerId);
        $lines = $this->normalizeLines($payload['lines'] ?? []);
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Confirm the reviewed allocation before saving.']);
        }
        $key = $this->nullable($payload['idempotency_key'] ?? null);

        return $this->allocationTransaction(function () use ($user, $payload, $centerId, $lines, $key): array {
            if ($key !== null) {
                $existing = IncomeAdjustment::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof IncomeAdjustment) {
                    return $this->adjustmentPayload($existing);
                }
            }
            $income = CenterIncome::query()->whereKey((int) ($payload['income_id'] ?? 0))->lockForUpdate()->firstOrFail();
            if ((int) $income->center_id !== $centerId) {
                throw ValidationException::withMessages(['income_id' => 'Income can only be adjusted against expenses of the same center.']);
            }
            $effective = $this->effectiveDate($payload['effective_date'] ?? $income->income_date?->toDateString(), $income);
            $claimIds = array_values(array_unique(array_map('intval', array_column($lines, 'expense_claim_id'))));
            sort($claimIds);
            ExpenseClaim::query()->whereIn('id', $claimIds === [] ? [-1] : $claimIds)->orderBy('id')->lockForUpdate()->get();
            IncomeAdjustmentLine::query()->where('center_income_id', $income->id)->orderBy('id')->lockForUpdate()->get();
            IncomeAdjustmentLine::query()->whereIn('expense_claim_id', $claimIds === [] ? [-1] : $claimIds)->orderBy('id')->lockForUpdate()->get();
            if ($key !== null) {
                $existing = IncomeAdjustment::query()->where('idempotency_key', $key)->first();
                if ($existing instanceof IncomeAdjustment) {
                    return $this->adjustmentPayload($existing);
                }
            }
            $this->assertAllocation($user, $centerId, $income, $effective, $lines, true);
            $total = '0.00';
            foreach ($lines as $line) {
                $total = Money::add($total, $line['amount']);
            }
            try {
                $adjustment = IncomeAdjustment::query()->create([
                    'center_id' => $centerId,
                    'reference' => 'TMP-'.uniqid(),
                    'effective_date' => $effective,
                    'mode' => (string) ($payload['mode'] ?? 'manual'),
                    'total_amount' => $total,
                    'idempotency_key' => $key,
                    'remarks' => $this->nullable($payload['remarks'] ?? null),
                    'created_by' => $user->id,
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                $existing = $key !== null ? IncomeAdjustment::query()->where('idempotency_key', $key)->first() : null;
                if ($existing instanceof IncomeAdjustment) {
                    return $this->adjustmentPayload($existing);
                }
                throw $exception;
            }
            $adjustment->update(['reference' => 'ADJ-'.str_pad((string) $adjustment->id, 6, '0', STR_PAD_LEFT)]);
            foreach ($lines as $line) {
                IncomeAdjustmentLine::query()->create([
                    'income_adjustment_id' => $adjustment->id,
                    'center_income_id' => $income->id,
                    'expense_claim_id' => $line['expense_claim_id'],
                    'amount' => $line['amount'],
                    'effective_date' => $effective,
                ]);
            }

            return $this->adjustmentPayload($adjustment->fresh('lines'));
        });
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    private function allocationTransaction(callable $callback): mixed
    {
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // REPEATABLE READ keeps the snapshot from the first read in the
            // request. After waiting on the income/claim row lock, allocation
            // totals must see the other Finance request that just committed.
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        return DB::transaction($callback, 3);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(User $user, ?int $centerId = null): array
    {
        abort_unless($this->access->canView($user), 403);
        $centerIds = $this->scopedCenters($user, $centerId);

        return IncomeAdjustment::query()
            ->with(['lines.claim', 'lines.income', 'lines.reversals', 'createdBy', 'center'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->orderByDesc('id')
            ->get()
            ->map(fn (IncomeAdjustment $row): array => $this->adjustmentPayload($row))
            ->values()
            ->all();
    }

    public function requestReversal(User $user, int $lineId, string $effectiveDate, string $reason): array
    {
        abort_unless($this->access->canRecord($user), 403);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for the reversal.']);
        }

        return DB::transaction(function () use ($user, $lineId, $effectiveDate, $reason): array {
            $line = IncomeAdjustmentLine::query()->with('adjustment')->whereKey($lineId)->lockForUpdate()->firstOrFail();
            $this->access->assertCenter($user, (int) $line->adjustment?->center_id);
            $this->assertNoOpenReversal($line);
            $date = $this->date($effectiveDate, 'effective_date');
            if ($date < $line->effective_date->toDateString()) {
                throw ValidationException::withMessages(['effective_date' => 'The reversal date cannot be earlier than the adjustment date.']);
            }
            $reversal = IncomeAdjustmentReversal::query()->create([
                'income_adjustment_line_id' => $line->id,
                'amount' => $line->amount,
                'effective_date' => $date,
                'reason' => $reason,
                'status' => 'requested',
                'requested_by' => $user->id,
                'requested_at' => now(),
            ]);

            return $this->reversalPayload($reversal);
        });
    }

    public function authorizeReversal(User $user, int $reversalId): array
    {
        abort_unless($this->access->canAuthorizeReversal($user), 403);

        return DB::transaction(function () use ($user, $reversalId): array {
            $reversal = IncomeAdjustmentReversal::query()->with('line.adjustment')->whereKey($reversalId)->lockForUpdate()->firstOrFail();
            $this->access->assertCenter($user, (int) $reversal->line?->adjustment?->center_id);
            if ($reversal->status !== 'requested') {
                throw ValidationException::withMessages(['reversal' => 'Only a requested reversal can be authorized.']);
            }
            $reversal->update([
                'status' => 'authorized',
                'authorized_by' => $user->id,
                'authorized_at' => now(),
            ]);

            return $this->reversalPayload($reversal->fresh());
        });
    }

    public function executeReversal(User $user, int $reversalId): array
    {
        abort_unless($this->access->canRecord($user), 403);

        return DB::transaction(function () use ($user, $reversalId): array {
            $reversal = IncomeAdjustmentReversal::query()->with('line.adjustment')->whereKey($reversalId)->lockForUpdate()->firstOrFail();
            $this->access->assertCenter($user, (int) $reversal->line?->adjustment?->center_id);
            if ($reversal->status === 'executed') {
                throw ValidationException::withMessages(['reversal' => 'This reversal has already been executed.']);
            }
            if ($reversal->status !== 'authorized') {
                throw ValidationException::withMessages(['reversal' => 'Director authorization is required before Finance can execute this reversal.']);
            }
            $reversal->update([
                'status' => 'executed',
                'executed_by' => $user->id,
                'executed_at' => now(),
            ]);

            return $this->reversalPayload($reversal->fresh());
        });
    }

    public function changeRate(User $user, string $rate, string $effectiveDate, string $reason): array
    {
        abort_unless($this->access->canChangeRate($user), 403);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for the interest rate change.']);
        }
        $normalized = $this->money($rate, 'monthly_rate');
        if (Money::compare($normalized, '0.00') < 0) {
            throw ValidationException::withMessages(['monthly_rate' => 'The interest rate cannot be negative.']);
        }
        $date = $this->date($effectiveDate, 'effective_date', false);
        if ($date < AttendanceCalendar::today()->toDateString()) {
            throw ValidationException::withMessages(['effective_date' => 'A rate change applies from today or a later date.']);
        }
        $previous = $this->calculator->rateOn(AttendanceCalendar::today()->toDateString());
        $row = \App\Models\ExpenseInterestRate::query()->create([
            'monthly_rate' => $normalized,
            'effective_date' => $date,
            'reason' => $reason,
            'changed_by' => $user->id,
        ]);

        return [
            'id' => $row->id,
            'previous_rate' => $previous,
            'monthly_rate' => Money::decimal((string) $row->monthly_rate),
            'effective_date' => $row->effective_date?->toDateString(),
            'reason' => $row->reason,
            'changed_by' => $user->name,
            'changed_at' => $row->created_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $user, ?int $centerId = null, ?string $asOf = null): array
    {
        abort_unless($this->access->canView($user), 403);
        $asOfDate = $this->calculator->businessDate($asOf);
        $centerIds = $this->scopedCenters($user, $centerId);
        $income = $this->incomeSummary($user, $centerId, $asOfDate);
        $claims = ExpenseClaim::query()
            ->with(['payment', 'items', 'center'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
            ->get()
            ->filter(function (ExpenseClaim $claim) use ($asOfDate): bool {
                $recorded = $this->calculator->recordedPaidDate($claim) ?? $claim->actual_paid_date?->toDateString();

                return $recorded === null || $recorded <= $asOfDate;
            });

        $paid = '0.00';
        $adjusted = '0.00';
        $active = '0.00';
        $unverified = '0.00';
        $accrued = '0.00';
        $monthly = '0.00';
        $pending = 0;
        $centers = [];
        foreach ($claims as $claim) {
            $statement = $this->calculator->statement($claim, $asOfDate);
            $paid = Money::add($paid, $statement['original_paid_amount']);
            $adjusted = Money::add($adjusted, $statement['adjusted_principal']);
            $active = Money::add($active, $statement['active_principal']);
            $unverified = Money::add($unverified, $statement['unverified_principal']);
            $accrued = Money::add($accrued, $statement['accrued_interest']);
            $monthly = Money::add($monthly, $statement['current_monthly_interest']);
            if ($statement['interest_status'] === 'paid_date_verification_pending') {
                $pending++;
            }
            $cid = (int) $claim->center_id;
            $centers[$cid] ??= [
                'center_id' => $cid,
                'center_name' => $claim->center?->name,
                'total_paid_expenses' => '0.00',
                'interest_active_principal' => '0.00',
                'total_accrued_interest' => '0.00',
                'paid_dates_pending_verification' => 0,
            ];
            $centers[$cid]['total_paid_expenses'] = Money::add($centers[$cid]['total_paid_expenses'], $statement['original_paid_amount']);
            $centers[$cid]['interest_active_principal'] = Money::add($centers[$cid]['interest_active_principal'], $statement['active_principal']);
            $centers[$cid]['total_accrued_interest'] = Money::add($centers[$cid]['total_accrued_interest'], $statement['accrued_interest']);
            if ($statement['interest_status'] === 'paid_date_verification_pending') {
                $centers[$cid]['paid_dates_pending_verification']++;
            }
        }

        return [
            'as_of' => $asOfDate,
            'total_paid_expenses' => $paid,
            'total_income_received' => $income['total_income_received'],
            'total_adjusted_income' => $income['total_adjusted_income'],
            'total_unadjusted_income' => $income['available_unadjusted_income'],
            'interest_closed_principal' => $adjusted,
            'interest_active_principal' => $active,
            'unverified_principal' => $unverified,
            'total_accrued_interest' => $accrued,
            'total_expenses_including_interest' => Money::add($paid, $accrued),
            'net_outstanding_including_interest' => Money::sub(Money::add($paid, $accrued), $adjusted),
            'current_monthly_interest' => $monthly,
            'paid_dates_pending_verification' => $pending,
            'centers' => array_values($centers),
        ];
    }

    private function assertNotDuplicate(int $centerId, string $amount, string $date, string $source, ?string $reference): void
    {
        $query = CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', '!=', CenterIncomeStatus::Cancelled->value)
            ->whereDate('income_date', $date)
            ->where('amount', $amount)
            ->where('category', $source);
        if ($reference !== null) {
            $query->where('reference', $reference);
        } else {
            $query->whereNull('reference');
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['reference' => 'This income receipt is already recorded.']);
        }
        if ($reference !== null && CenterIncome::query()
            ->where('center_id', $centerId)
            ->where('status', '!=', CenterIncomeStatus::Cancelled->value)
            ->where('reference', $reference)
            ->exists()) {
            throw ValidationException::withMessages(['reference' => 'This payment reference is already used for the center.']);
        }
    }

    /**
     * @param  list<array{expense_claim_id: int, amount: string}>  $lines
     */
    private function assertAllocation(User $user, int $centerId, CenterIncome $income, string $effective, array $lines, bool $writing): void
    {
        if ($income->status !== CenterIncomeStatus::Verified) {
            throw ValidationException::withMessages(['income_id' => 'Only a verified income receipt can be adjusted.']);
        }
        if ($income->income_date !== null && $income->income_date->toDateString() > $this->calculator->businessDate()) {
            throw ValidationException::withMessages(['income_id' => 'This income receipt is dated in the future.']);
        }
        $available = Money::sub(Money::decimal($income->amount), $this->adjustedAmount($income, $this->calculator->businessDate()));
        $total = '0.00';
        $seen = [];
        foreach ($lines as $line) {
            if (isset($seen[$line['expense_claim_id']])) {
                throw ValidationException::withMessages(['lines' => 'Each expense can appear only once in an allocation.']);
            }
            $seen[$line['expense_claim_id']] = true;
            $claim = ExpenseClaim::query()->find($line['expense_claim_id']);
            if (! $claim instanceof ExpenseClaim || (int) $claim->center_id !== $centerId) {
                throw ValidationException::withMessages(['lines' => 'Income can only be adjusted against expenses of the same center.']);
            }
            $this->access->assertCenter($user, (int) $claim->center_id);
            if ($claim->paid_date_verified_at === null || $claim->actual_paid_date === null) {
                throw ValidationException::withMessages(['lines' => 'Verify the actual paid date before adjusting income against this expense.']);
            }
            if ($effective < $claim->actual_paid_date->toDateString()) {
                throw ValidationException::withMessages(['effective_date' => 'The adjustment date cannot be earlier than the expense actual paid date.']);
            }
            $statement = $this->calculator->statement($claim);
            if (Money::compare($line['amount'], $statement['active_principal']) > 0) {
                throw ValidationException::withMessages(['lines' => 'The adjustment cannot exceed the remaining expense principal.']);
            }
            if (! Money::isPositive($line['amount'])) {
                throw ValidationException::withMessages(['lines' => 'Enter an adjustment amount greater than zero.']);
            }
            $total = Money::add($total, $line['amount']);
        }
        if (Money::compare($total, $available) > 0) {
            throw ValidationException::withMessages(['lines' => 'The adjustment cannot exceed the available unadjusted income.']);
        }
        if ($writing && Money::compare($total, '0.00') <= 0) {
            throw ValidationException::withMessages(['lines' => 'Enter at least one adjustment amount.']);
        }
    }

    /**
     * @return list<array{expense_claim_id: int, amount: string}>
     */
    private function fifo(User $user, int $centerId, CenterIncome $income, string $effective, string $total): array
    {
        $available = Money::sub(Money::decimal($income->amount), $this->adjustedAmount($income, $this->calculator->businessDate()));
        if (Money::compare($total, $available) > 0) {
            throw ValidationException::withMessages(['total_amount' => 'The adjustment cannot exceed the available unadjusted income.']);
        }
        $remaining = $total;
        $lines = [];
        foreach ($this->eligibleExpenses($user, $centerId, $effective) as $expense) {
            if (! Money::isPositive($remaining)) {
                break;
            }
            if ($effective < (string) $expense['actual_paid_date']) {
                continue;
            }
            $take = Money::compare($remaining, $expense['remaining_active_principal']) < 0
                ? $remaining
                : $expense['remaining_active_principal'];
            if (! Money::isPositive($take)) {
                continue;
            }
            $lines[] = ['expense_claim_id' => (int) $expense['expense_claim_id'], 'amount' => $take];
            $remaining = Money::sub($remaining, $take);
        }
        if (Money::isPositive($remaining)) {
            throw ValidationException::withMessages(['total_amount' => 'There is not enough eligible expense principal for this amount.']);
        }

        return $lines;
    }

    /**
     * @return list<array{expense_claim_id: int, amount: string}>
     */
    private function normalizeLines(mixed $lines): array
    {
        if (! is_array($lines)) {
            return [];
        }
        $normalized = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $amount = $this->money($line['amount'] ?? '0', 'amount', true);
            if (! Money::isPositive($amount)) {
                continue;
            }
            $normalized[] = [
                'expense_claim_id' => (int) ($line['expense_claim_id'] ?? $line['id'] ?? 0),
                'amount' => $amount,
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{expense_claim_id: int, amount: string}>  $lines
     * @return array<string, mixed>
     */
    private function previewPayload(User $user, int $centerId, CenterIncome $income, string $effective, string $mode, array $lines): array
    {
        $total = '0.00';
        foreach ($lines as $line) {
            $total = Money::add($total, $line['amount']);
        }
        $available = Money::sub(Money::decimal($income->amount), $this->adjustedAmount($income, $this->calculator->businessDate()));
        $active = '0.00';
        $monthly = '0.00';
        foreach ($this->eligibleExpenses($user, $centerId, $effective) as $expense) {
            $allocated = '0.00';
            foreach ($lines as $line) {
                if ((int) $line['expense_claim_id'] === (int) $expense['expense_claim_id']) {
                    $allocated = $line['amount'];
                }
            }
            $remaining = Money::sub($expense['remaining_active_principal'], $allocated);
            $active = Money::add($active, $remaining);
            $monthly = Money::add($monthly, $this->calculator->monthlyInterest($remaining, $expense['monthly_interest_rate']));
        }

        return [
            'center_id' => $centerId,
            'income_id' => $income->id,
            'available_income' => $available,
            'effective_date' => $effective,
            'mode' => $mode,
            'lines' => $lines,
            'total_selected_adjustment' => $total,
            'remaining_unadjusted_income' => Money::sub($available, $total),
            'remaining_interest_active_principal' => $active,
            'revised_monthly_interest' => $monthly,
        ];
    }

    private function adjustedAmount(CenterIncome $income, string $asOf): string
    {
        $total = '0.00';
        $lines = IncomeAdjustmentLine::query()
            ->with('reversals')
            ->where('center_income_id', $income->id)
            ->whereDate('effective_date', '<=', $asOf)
            ->get();
        foreach ($lines as $line) {
            $reversed = $line->reversals->first(fn (IncomeAdjustmentReversal $row): bool => $row->status === 'executed'
                && $row->effective_date !== null
                && $row->effective_date->toDateString() <= $asOf);
            if ($reversed === null) {
                $total = Money::add($total, Money::decimal($line->amount));
            }
        }

        return $total;
    }

    private function incomeForCenter(int $incomeId, int $centerId): CenterIncome
    {
        $income = CenterIncome::query()->find($incomeId);
        if (! $income instanceof CenterIncome || (int) $income->center_id !== $centerId) {
            throw ValidationException::withMessages(['income_id' => 'Select an income receipt for this center.']);
        }

        return $income;
    }

    private function effectiveDate(mixed $value, CenterIncome $income): string
    {
        $date = $this->date($value ?: $income->income_date?->toDateString(), 'effective_date');
        if ($income->income_date !== null && $date < $income->income_date->toDateString()) {
            throw ValidationException::withMessages(['effective_date' => 'The adjustment date cannot be earlier than the income received date.']);
        }

        return $date;
    }

    private function assertNoOpenReversal(IncomeAdjustmentLine $line): void
    {
        $open = IncomeAdjustmentReversal::query()
            ->where('income_adjustment_line_id', $line->id)
            ->whereIn('status', ['requested', 'authorized', 'executed'])
            ->exists();
        if ($open) {
            throw ValidationException::withMessages(['reversal' => 'This adjustment already has a reversal.']);
        }
    }

    /**
     * @return list<int>
     */
    private function scopedCenters(User $user, ?int $centerId): array
    {
        $ids = $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);

            return [$centerId];
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function incomePayload(CenterIncome $income, ?string $asOf = null): array
    {
        $asOfDate = $this->calculator->businessDate($asOf);
        $adjusted = $this->adjustedAmount($income, $asOfDate);

        return $income->toApiArray() + [
            'adjusted_amount' => $adjusted,
            'available_amount' => Money::sub(Money::decimal($income->amount), $adjusted),
            'source' => $income->category,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustmentPayload(IncomeAdjustment $adjustment): array
    {
        $adjustment->loadMissing(['lines.claim', 'lines.income', 'lines.reversals', 'createdBy', 'center']);

        return [
            'id' => $adjustment->id,
            'reference' => $adjustment->reference,
            'center_id' => $adjustment->center_id,
            'center_name' => $adjustment->center?->name,
            'effective_date' => $adjustment->effective_date?->toDateString(),
            'mode' => $adjustment->mode,
            'total_amount' => Money::decimal($adjustment->total_amount),
            'remarks' => $adjustment->remarks,
            'created_by' => $adjustment->createdBy?->name,
            'created_at' => $adjustment->created_at?->toDateTimeString(),
            'lines' => $adjustment->lines->map(fn (IncomeAdjustmentLine $line): array => [
                'id' => $line->id,
                'expense_claim_id' => $line->expense_claim_id,
                'claim_number' => $line->claim?->claim_number,
                'income_id' => $line->center_income_id,
                'income_reference' => $line->income?->reference,
                'amount' => Money::decimal($line->amount),
                'effective_date' => $line->effective_date?->toDateString(),
                'reversal' => $line->reversals->sortByDesc('id')->first()?->only(['id', 'status', 'effective_date', 'reason']),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reversalPayload(IncomeAdjustmentReversal $reversal): array
    {
        return [
            'id' => $reversal->id,
            'line_id' => $reversal->income_adjustment_line_id,
            'amount' => Money::decimal($reversal->amount),
            'effective_date' => $reversal->effective_date?->toDateString(),
            'reason' => $reversal->reason,
            'status' => $reversal->status,
            'requested_by' => $reversal->requested_by,
            'authorized_by' => $reversal->authorized_by,
            'executed_by' => $reversal->executed_by,
            'executed_at' => $reversal->executed_at?->toDateTimeString(),
        ];
    }

    private function money(mixed $value, string $field, bool $allowZero = false): string
    {
        try {
            $amount = Money::decimal(is_numeric($value) || is_string($value) ? (string) $value : null);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Enter a valid amount.']);
        }
        if (Money::compare($amount, '0.00') < 0 || (! $allowZero && ! Money::isPositive($amount))) {
            throw ValidationException::withMessages([$field => 'Enter an amount greater than zero.']);
        }
        if (is_string($value) && preg_match('/\.\d{3,}/', $value)) {
            throw ValidationException::withMessages([$field => 'Amounts can have at most two decimal places.']);
        }

        return $amount;
    }

    private function date(mixed $value, string $field, bool $rejectFuture = true): string
    {
        try {
            $date = Carbon::parse((string) $value, AttendanceCalendar::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Enter a valid date.']);
        }
        if ($rejectFuture && $date > AttendanceCalendar::today()->toDateString()) {
            throw ValidationException::withMessages([$field => 'The date cannot be in the future.']);
        }

        return $date;
    }

    private function nullable(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function assertExpenseInterestAdjustmentsAllowed(mixed $effectiveDate): void
    {
        $calculator = app(\App\Services\Budget\CenterBudgetCalculator::class);
        if (! $calculator->expenseInterestDisabled()) {
            return;
        }
        $date = $effectiveDate ? $calculator->businessDate((string) $effectiveDate) : $calculator->businessDate();
        if ($date >= $calculator->cutoverDate()) {
            throw ValidationException::withMessages([
                'adjustment' => 'Expense-wise income adjustment is discontinued. Record income as a center budget credit.',
            ]);
        }
    }
}
