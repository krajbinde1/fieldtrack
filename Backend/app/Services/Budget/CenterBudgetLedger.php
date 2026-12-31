<?php

namespace App\Services\Budget;

use App\Enums\CenterIncomeStatus;
use App\Models\CenterBudget;
use App\Models\CenterBudgetLedgerEntry;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\CenterIncome;
use App\Models\CenterPrincipalLedgerEntry;
use App\Models\CenterPrincipalRepayment;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

final class CenterBudgetLedger
{
    public function __construct(private readonly CenterBudgetCalculator $calculator) {}

    public function postBudget(
        int $centerId,
        string $date,
        string $type,
        string $reference,
        string $description,
        string $debit,
        string $credit,
        ?string $sourceType,
        ?int $sourceId,
        ?string $idempotencyKey,
        ?User $user,
    ): CenterBudgetLedgerEntry {
        if ($idempotencyKey !== null) {
            $existing = CenterBudgetLedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing instanceof CenterBudgetLedgerEntry) {
                return $existing;
            }
        }

        $previous = CenterBudgetLedgerEntry::query()
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();
        $opening = '0.00';
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        if ($previous instanceof CenterBudgetLedgerEntry) {
            $opening = Money::decimal($previous->running_balance);
        } elseif ($budget instanceof CenterBudget && $budget->isActive()) {
            $opening = Money::decimal($budget->opening_available_budget);
        }
        $running = Money::add(Money::sub($opening, $debit), $credit);

        return CenterBudgetLedgerEntry::query()->create([
            'center_id' => $centerId,
            'entry_date' => $date,
            'transaction_type' => $type,
            'reference' => $reference,
            'description' => $description,
            'debit' => Money::decimal($debit),
            'credit' => Money::decimal($credit),
            'running_balance' => $running,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'idempotency_key' => $idempotencyKey,
            'posted_by' => $user?->id,
        ]);
    }

    public function postPrincipal(
        int $centerId,
        string $date,
        string $type,
        string $reference,
        string $creditAmount,
        string $repaymentAmount,
        ?string $sourceType,
        ?int $sourceId,
    ): CenterPrincipalLedgerEntry {
        $snapshot = $this->calculator->snapshot($centerId, $date);

        return CenterPrincipalLedgerEntry::query()->create([
            'center_id' => $centerId,
            'entry_date' => $date,
            'transaction_type' => $type,
            'reference' => $reference,
            'credit_amount' => Money::decimal($creditAmount),
            'repayment_amount' => Money::decimal($repaymentAmount),
            'outstanding_principal' => $snapshot['outstanding_company_principal'],
            'monthly_rate' => $this->calculator->monthlyRate(),
            'interest_days' => 0,
            'accrued_interest' => $snapshot['total_accrued_interest'],
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ]);
    }

    /**
     * Display ledger from posted budget rows plus existing source records that were
     * never posted because opening balances are unverified. Does not write entries.
     *
     * @return list<array<string, mixed>>
     */
    public function reconciledBudgetRows(int $centerId, ?string $from = null, ?string $to = null, ?string $type = null, ?string $reference = null): array
    {
        $posted = $this->budgetRows($centerId);
        $seen = [];
        foreach ($posted as $row) {
            $seen[$this->sourceKey($row['source_type'] ?? null, $row['source_id'] ?? null, $row['transaction_type'] ?? null, $row['reference'] ?? null)] = true;
        }

        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $active = $budget instanceof CenterBudget && $budget->isActive();
        $openingDate = $active ? $budget->opening_as_of?->toDateString() : null;
        $merged = $posted;

        foreach (CenterFundCredit::query()->where('center_id', $centerId)->whereNull('reversed_at')->orderBy('credited_on')->orderBy('id')->get() as $credit) {
            $key = $this->sourceKey(CenterFundCredit::class, $credit->id, 'company_fund_credit', $credit->reference);
            if (isset($seen[$key])) {
                continue;
            }
            $merged[] = $this->displayRow(
                $credit->credited_on?->toDateString(),
                'company_fund_credit',
                (string) $credit->reference,
                'Company fund credit '.$credit->reference,
                '0.00',
                Money::decimal($credit->amount),
                CenterFundCredit::class,
                (int) $credit->id,
            );
        }

        foreach (CenterIncome::query()->where('center_id', $centerId)->where('status', CenterIncomeStatus::Verified)->orderBy('income_date')->orderBy('id')->get() as $income) {
            $incomeDate = $income->income_date?->toDateString();
            if ($incomeDate === null || ($openingDate !== null && $incomeDate <= $openingDate)) {
                continue;
            }
            $reference = (string) ($income->reference ?: 'INC-'.$income->id);
            $key = $this->sourceKey(CenterIncome::class, $income->id, 'income_credit', $reference);
            if (isset($seen[$key])) {
                continue;
            }
            $merged[] = $this->displayRow(
                $incomeDate,
                'income_credit',
                $reference,
                'Income received: '.$income->category,
                '0.00',
                Money::decimal($income->amount),
                CenterIncome::class,
                (int) $income->id,
            );
        }

        foreach ($this->calculator->paidExpenseMovements($centerId, null, $openingDate) as $expense) {
            $key = $this->sourceKey(ExpenseClaim::class, $expense['source_id'], 'expense_payment', $expense['reference']);
            if (isset($seen[$key])) {
                continue;
            }
            $merged[] = $this->displayRow(
                $expense['date'],
                'expense_payment',
                $expense['reference'],
                $expense['description'],
                $expense['amount'],
                '0.00',
                ExpenseClaim::class,
                $expense['source_id'],
            );
        }

        foreach (CenterBudgetWithdrawal::query()->where('center_id', $centerId)->whereNull('reversed_at')->orderBy('withdrawn_on')->orderBy('id')->get() as $withdrawal) {
            $interestKey = $this->sourceKey(CenterBudgetWithdrawal::class, $withdrawal->id, 'interest_payment', $withdrawal->reference);
            $principalKey = $this->sourceKey(CenterBudgetWithdrawal::class, $withdrawal->id, 'principal_return', $withdrawal->reference);
            $legacyKey = $this->sourceKey(CenterBudgetWithdrawal::class, $withdrawal->id, 'withdrawal_to_company', $withdrawal->reference);
            if (isset($seen[$interestKey]) || isset($seen[$principalKey]) || isset($seen[$legacyKey])) {
                continue;
            }
            $interestPaid = \Illuminate\Support\Facades\Schema::hasColumn('center_budget_withdrawals', 'interest_paid')
                ? Money::decimal($withdrawal->interest_paid ?? '0.00')
                : '0.00';
            $principalReturned = Money::decimal($withdrawal->principal_repaid ?? '0.00');
            if (Money::isPositive($interestPaid)) {
                $merged[] = $this->displayRow(
                    $withdrawal->withdrawn_on?->toDateString(),
                    'interest_payment',
                    (string) $withdrawal->reference,
                    'Interest payment '.$withdrawal->reference,
                    $interestPaid,
                    '0.00',
                    CenterBudgetWithdrawal::class,
                    (int) $withdrawal->id,
                );
            }
            if (Money::isPositive($principalReturned)) {
                $merged[] = $this->displayRow(
                    $withdrawal->withdrawn_on?->toDateString(),
                    'principal_return',
                    (string) $withdrawal->reference,
                    'Principal return '.$withdrawal->reference,
                    $principalReturned,
                    '0.00',
                    CenterBudgetWithdrawal::class,
                    (int) $withdrawal->id,
                );
            }
            if (! Money::isPositive($interestPaid) && ! Money::isPositive($principalReturned)) {
                $merged[] = $this->displayRow(
                    $withdrawal->withdrawn_on?->toDateString(),
                    'withdrawal_to_company',
                    (string) $withdrawal->reference,
                    'Fund returned to company '.$withdrawal->reference,
                    Money::decimal($withdrawal->amount),
                    '0.00',
                    CenterBudgetWithdrawal::class,
                    (int) $withdrawal->id,
                );
            }
        }

        usort($merged, function (array $left, array $right): int {
            return $this->chronologicalCompare(
                (string) ($left['date'] ?? ''),
                (string) ($left['transaction_type'] ?? ''),
                $left['id'] ?? PHP_INT_MAX,
                (string) ($right['date'] ?? ''),
                (string) ($right['transaction_type'] ?? ''),
                $right['id'] ?? PHP_INT_MAX,
            );
        });

        $hasOpeningRow = collect($merged)->contains(fn (array $row): bool => ($row['transaction_type'] ?? '') === 'opening_balance');
        $running = (! $hasOpeningRow && $active) ? Money::decimal($budget->opening_available_budget) : '0.00';
        foreach ($merged as &$row) {
            $running = Money::add(Money::sub($running, $row['debit'] ?? '0.00'), $row['credit'] ?? '0.00');
            $row['running_balance'] = $running;
        }
        unset($row);

        return array_values(array_filter($merged, function (array $row) use ($from, $to, $type, $reference): bool {
            if ($from !== null && ($row['date'] ?? '') < $from) {
                return false;
            }
            if ($to !== null && ($row['date'] ?? '') > $to) {
                return false;
            }
            if ($type !== null && $type !== '' && ($row['transaction_type'] ?? '') !== $type) {
                return false;
            }
            if ($reference !== null && $reference !== '' && ! str_contains(strtolower((string) ($row['reference'] ?? '')), strtolower($reference))) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function reconciledPrincipalRows(int $centerId, ?string $from = null, ?string $to = null): array
    {
        $posted = $this->principalRows($centerId);
        $seen = [];
        foreach ($posted as $row) {
            $seen[($row['transaction_type'] ?? '').':'.($row['reference'] ?? '')] = true;
        }
        $merged = $posted;
        foreach (CenterFundCredit::query()->where('center_id', $centerId)->whereNull('reversed_at')->orderBy('credited_on')->orderBy('id')->get() as $credit) {
            $key = 'fund_credit:'.$credit->reference;
            if (isset($seen[$key])) {
                continue;
            }
            $merged[] = [
                'id' => null,
                'fund_credit_date' => $credit->credited_on?->toDateString(),
                'fund_credit_amount' => Money::decimal($credit->amount),
                'principal_repayment_date' => null,
                'principal_repayment_amount' => '0.00',
                'outstanding_principal' => '0.00',
                'interest_rate' => $this->calculator->monthlyRate(),
                'interest_days' => 0,
                'accrued_interest' => '0.00',
                'transaction_type' => 'fund_credit',
                'reference' => $credit->reference,
                'entry_date' => $credit->credited_on?->toDateString(),
            ];
        }
        foreach (CenterPrincipalRepayment::query()->where('center_id', $centerId)->orderBy('repaid_on')->orderBy('id')->get() as $repayment) {
            $reference = 'PR-'.$repayment->id;
            $already = collect($merged)->contains(function (array $row) use ($repayment): bool {
                return ($row['transaction_type'] ?? '') === 'principal_repayment'
                    && Money::compare((string) ($row['principal_repayment_amount'] ?? '0.00'), Money::decimal($repayment->amount)) === 0
                    && (($row['principal_repayment_date'] ?? '') === $repayment->repaid_on?->toDateString());
            });
            if ($already) {
                continue;
            }
            $merged[] = [
                'id' => null,
                'fund_credit_date' => null,
                'fund_credit_amount' => '0.00',
                'principal_repayment_date' => $repayment->repaid_on?->toDateString(),
                'principal_repayment_amount' => Money::decimal($repayment->amount),
                'outstanding_principal' => '0.00',
                'interest_rate' => $this->calculator->monthlyRate(),
                'interest_days' => 0,
                'accrued_interest' => '0.00',
                'transaction_type' => 'principal_repayment',
                'reference' => $reference,
                'entry_date' => $repayment->repaid_on?->toDateString(),
            ];
        }

        usort($merged, function (array $left, array $right): int {
            $leftDate = $left['entry_date'] ?? $left['fund_credit_date'] ?? $left['principal_repayment_date'] ?? '';
            $rightDate = $right['entry_date'] ?? $right['fund_credit_date'] ?? $right['principal_repayment_date'] ?? '';

            return $this->chronologicalCompare(
                (string) $leftDate,
                (string) ($left['transaction_type'] ?? ''),
                $left['id'] ?? PHP_INT_MAX,
                (string) $rightDate,
                (string) ($right['transaction_type'] ?? ''),
                $right['id'] ?? PHP_INT_MAX,
            );
        });

        $budget = CenterBudget::query()->where('center_id', $centerId)->first();
        $hasOpeningRow = collect($merged)->contains(fn (array $row): bool => ($row['transaction_type'] ?? '') === 'opening_principal');
        $running = (! $hasOpeningRow && $budget instanceof CenterBudget && $budget->isActive())
            ? Money::decimal($budget->opening_principal)
            : '0.00';
        foreach ($merged as &$row) {
            $date = $row['fund_credit_date'] ?? $row['principal_repayment_date'] ?? $row['entry_date'] ?? null;
            $running = Money::sub(Money::add($running, $row['fund_credit_amount'] ?? '0.00'), $row['principal_repayment_amount'] ?? '0.00');
            if (Money::compare($running, '0.00') < 0) {
                $running = '0.00';
            }
            $row['outstanding_principal'] = $running;
            if (is_string($date) && $date !== '') {
                $row['accrued_interest'] = $this->calculator->snapshot($centerId, $date)['total_accrued_interest'];
            }
        }
        unset($row);

        return array_values(array_filter($merged, function (array $row) use ($from, $to): bool {
            $date = $row['fund_credit_date'] ?? $row['principal_repayment_date'] ?? $row['entry_date'] ?? '';
            if ($from !== null && $date < $from) {
                return false;
            }
            if ($to !== null && $date > $to) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function budgetRows(int $centerId, ?string $from = null, ?string $to = null, ?string $type = null, ?string $reference = null): array
    {
        return CenterBudgetLedgerEntry::query()
            ->with('poster')
            ->where('center_id', $centerId)
            ->whereNull('reversed_at')
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('entry_date', '<=', $to))
            ->when($type, fn ($query) => $query->where('transaction_type', $type))
            ->when($reference, fn ($query) => $query->where('reference', 'like', '%'.$reference.'%'))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->sort(fn (CenterBudgetLedgerEntry $left, CenterBudgetLedgerEntry $right): int => $this->chronologicalCompare(
                $left->entry_date?->toDateString() ?? '',
                (string) $left->transaction_type,
                $left->id,
                $right->entry_date?->toDateString() ?? '',
                (string) $right->transaction_type,
                $right->id,
            ))
            ->values()
            ->map(fn (CenterBudgetLedgerEntry $row): array => [
                'id' => $row->id,
                'date' => $row->entry_date?->toDateString(),
                'transaction_type' => $row->transaction_type,
                'reference' => $row->reference,
                'description' => $row->description,
                'debit' => $row->debit,
                'credit' => $row->credit,
                'running_balance' => $row->running_balance,
                'entered_by' => $row->poster?->name,
                'source_type' => $row->source_type,
                'source_id' => $row->source_id,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function principalRows(int $centerId, ?string $from = null, ?string $to = null): array
    {
        return CenterPrincipalLedgerEntry::query()
            ->where('center_id', $centerId)
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('entry_date', '<=', $to))
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->map(fn (CenterPrincipalLedgerEntry $row): array => [
                'id' => $row->id,
                'fund_credit_date' => $row->transaction_type === 'fund_credit' || $row->transaction_type === 'opening_principal' ? $row->entry_date?->toDateString() : null,
                'fund_credit_amount' => $row->credit_amount,
                'principal_repayment_date' => $row->transaction_type === 'principal_repayment' ? $row->entry_date?->toDateString() : null,
                'principal_repayment_amount' => $row->repayment_amount,
                'outstanding_principal' => $row->outstanding_principal,
                'interest_rate' => $row->monthly_rate,
                'interest_days' => $row->interest_days,
                'accrued_interest' => $row->accrued_interest,
                'transaction_type' => $row->transaction_type,
                'reference' => $row->reference,
                'entry_date' => $row->entry_date?->toDateString(),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function displayRow(
        ?string $date,
        string $type,
        string $reference,
        string $description,
        string $debit,
        string $credit,
        string $sourceType,
        int $sourceId,
    ): array {
        return [
            'id' => null,
            'date' => $date,
            'transaction_type' => $type,
            'reference' => $reference,
            'description' => $description,
            'debit' => Money::decimal($debit),
            'credit' => Money::decimal($credit),
            'running_balance' => '0.00',
            'entered_by' => null,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
        ];
    }

    private function sourceKey(mixed $sourceType, mixed $sourceId, mixed $type, mixed $reference): string
    {
        if ($sourceType && $sourceId) {
            return (string) $sourceType.':'.(string) $sourceId;
        }

        return (string) $type.':'.(string) $reference;
    }

    public function rebuildRunningBalances(int $centerId): void
    {
        DB::transaction(function () use ($centerId): void {
            $budget = CenterBudget::query()->where('center_id', $centerId)->lockForUpdate()->first();
            $running = $budget instanceof CenterBudget && $budget->isActive()
                ? Money::decimal($budget->opening_available_budget)
                : '0.00';
            $rows = CenterBudgetLedgerEntry::query()
                ->where('center_id', $centerId)
                ->whereNull('reversed_at')
                ->orderBy('entry_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->sort(fn (CenterBudgetLedgerEntry $left, CenterBudgetLedgerEntry $right): int => $this->chronologicalCompare(
                    $left->entry_date?->toDateString() ?? '',
                    (string) $left->transaction_type,
                    $left->id,
                    $right->entry_date?->toDateString() ?? '',
                    (string) $right->transaction_type,
                    $right->id,
                ))
                ->values();
            foreach ($rows as $row) {
                $running = Money::add(Money::sub($running, $row->debit), $row->credit);
                $row->update(['running_balance' => $running]);
            }
        });
    }

    public function rebuildPrincipalSnapshots(int $centerId): void
    {
        $rows = CenterPrincipalLedgerEntry::query()
            ->where('center_id', $centerId)
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->sort(fn (CenterPrincipalLedgerEntry $left, CenterPrincipalLedgerEntry $right): int => $this->chronologicalCompare(
                $left->entry_date?->toDateString() ?? '',
                (string) $left->transaction_type,
                $left->id,
                $right->entry_date?->toDateString() ?? '',
                (string) $right->transaction_type,
                $right->id,
            ))
            ->values();
        foreach ($rows as $row) {
            $date = $row->entry_date?->toDateString();
            if ($date === null) {
                continue;
            }
            $snapshot = $this->calculator->snapshot($centerId, $date);
            $row->update([
                'outstanding_principal' => $snapshot['outstanding_company_principal'],
                'monthly_rate' => $this->calculator->rateOn($date),
                'accrued_interest' => $snapshot['total_accrued_interest'],
            ]);
        }
    }

    private function chronologicalCompare(string $leftDate, string $leftType, mixed $leftId, string $rightDate, string $rightType, mixed $rightId): int
    {
        return [$leftDate, $this->chronologicalRank($leftType), $leftId]
            <=> [$rightDate, $this->chronologicalRank($rightType), $rightId];
    }

    private function chronologicalRank(string $type): int
    {
        return match ($type) {
            'opening_balance', 'opening_principal' => 1,
            'company_fund_credit', 'fund_credit' => 2,
            'income_credit' => 3,
            'expense_payment' => 4,
            'interest_payment' => 5,
            'principal_return', 'principal_repayment', 'withdrawal_to_company' => 6,
            'authorized_reversal', 'reversal' => 7,
            default => 8,
        };
    }
}
