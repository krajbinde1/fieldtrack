<?php

namespace App\Services\Budget;

use App\Models\CenterBudget;
use App\Models\CenterBudgetLedgerEntry;
use App\Models\CenterPrincipalLedgerEntry;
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
                'fund_credit_date' => $row->transaction_type === 'fund_credit' ? $row->entry_date?->toDateString() : null,
                'fund_credit_amount' => $row->credit_amount,
                'principal_repayment_date' => $row->transaction_type === 'principal_repayment' ? $row->entry_date?->toDateString() : null,
                'principal_repayment_amount' => $row->repayment_amount,
                'outstanding_principal' => $row->outstanding_principal,
                'interest_rate' => $row->monthly_rate,
                'interest_days' => $row->interest_days,
                'accrued_interest' => $row->accrued_interest,
                'transaction_type' => $row->transaction_type,
                'reference' => $row->reference,
            ])
            ->all();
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
                ->get();
            foreach ($rows as $row) {
                $running = Money::add(Money::sub($running, $row->debit), $row->credit);
                $row->update(['running_balance' => $running]);
            }
        });
    }
}
