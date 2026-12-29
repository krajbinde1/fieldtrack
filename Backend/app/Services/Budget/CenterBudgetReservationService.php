<?php

namespace App\Services\Budget;

use App\Models\Center;
use App\Models\CenterBudget;
use App\Models\CenterBudgetReservation;
use App\Models\ExpenseClaim;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

final class CenterBudgetReservationService
{
    public function __construct(
        private readonly CenterBudgetCalculator $calculator,
        private readonly CenterBudgetNotifier $notifier,
        private readonly CenterBudgetLedger $ledger,
    ) {}

    public function assertCanSpend(ExpenseClaim $claim, ?string $amount = null): void
    {
        $centerId = (int) $claim->center_id;
        if (! $this->calculator->enforcementActive($centerId)) {
            return;
        }
        $needed = Money::decimal($amount ?? $claim->total_amount);
        $existing = CenterBudgetReservation::query()
            ->where('expense_claim_id', $claim->id)
            ->where('status', 'active')
            ->first();
        $available = $this->calculator->snapshot($centerId)['available_budget'];
        if ($existing instanceof CenterBudgetReservation) {
            $available = Money::add($available, $existing->amount);
        }
        if (Money::compare($available, $needed) >= 0) {
            return;
        }
        $shortfall = Money::sub($needed, $available);
        $claim->loadMissing('center');
        if ($claim->center instanceof Center) {
            $this->notifier->insufficientBudget($claim->center, $available, $needed, $shortfall);
        }

        throw ValidationException::withMessages([
            'budget' => 'Insufficient center budget. Available ₹'.$available.'. Requested ₹'.$needed.'. Shortfall ₹'.$shortfall.'. Request additional funds.',
            'available_budget' => $available,
            'requested_amount' => $needed,
            'budget_shortfall' => $shortfall,
            'request_fund' => '1',
        ]);
    }

    public function reserve(ExpenseClaim $claim): void
    {
        $centerId = (int) $claim->center_id;
        if (! $this->calculator->enforcementActive($centerId)) {
            return;
        }
        $this->lockCenter($centerId);
        $this->assertCanSpend($claim);
        $amount = Money::decimal($claim->total_amount);
        $existing = CenterBudgetReservation::query()
            ->where('expense_claim_id', $claim->id)
            ->lockForUpdate()
            ->first();
        if ($existing instanceof CenterBudgetReservation) {
            $existing->update([
                'amount' => $amount,
                'status' => 'active',
                'reserved_at' => $existing->reserved_at ?? now(),
                'released_at' => null,
                'utilized_at' => null,
            ]);

            return;
        }
        CenterBudgetReservation::query()->create([
            'center_id' => $centerId,
            'expense_claim_id' => $claim->id,
            'amount' => $amount,
            'status' => 'active',
            'reserved_at' => now(),
        ]);
    }

    public function recalculate(ExpenseClaim $claim): void
    {
        $centerId = (int) $claim->center_id;
        if (! $this->calculator->enforcementActive($centerId)) {
            return;
        }
        $reservation = CenterBudgetReservation::query()
            ->where('expense_claim_id', $claim->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();
        if (! $reservation instanceof CenterBudgetReservation) {
            return;
        }
        $this->assertCanSpend($claim);
        $reservation->update(['amount' => Money::decimal($claim->total_amount)]);
    }

    public function release(ExpenseClaim $claim): void
    {
        $reservation = CenterBudgetReservation::query()
            ->where('expense_claim_id', $claim->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();
        if (! $reservation instanceof CenterBudgetReservation) {
            return;
        }
        $reservation->update([
            'status' => 'released',
            'released_at' => now(),
        ]);
    }

    public function utilize(ExpenseClaim $claim, ?\App\Models\User $user = null, ?string $paidOn = null): void
    {
        $centerId = (int) $claim->center_id;
        if (! $this->calculator->enforcementActive($centerId) && ! $this->budgetActivated($centerId)) {
            return;
        }
        $this->lockCenter($centerId);
        $reservation = CenterBudgetReservation::query()
            ->where('expense_claim_id', $claim->id)
            ->lockForUpdate()
            ->first();
        $amount = Money::decimal($claim->total_amount);
        if ($reservation instanceof CenterBudgetReservation && $reservation->status === 'utilized') {
            return;
        }
        if ($reservation instanceof CenterBudgetReservation) {
            $reservation->update([
                'status' => 'utilized',
                'utilized_at' => now(),
                'amount' => $amount,
            ]);
        }
        $date = $paidOn ?? $this->calculator->businessDate();
        $this->ledger->postBudget(
            $centerId,
            $date,
            'expense_payment',
            (string) $claim->claim_number,
            'Expense payment '.$claim->claim_number,
            $amount,
            '0.00',
            ExpenseClaim::class,
            (int) $claim->id,
            'expense-pay:'.$claim->id,
            $user,
        );
    }

    private function budgetActivated(int $centerId): bool
    {
        $budget = CenterBudget::query()->where('center_id', $centerId)->first();

        return $budget instanceof CenterBudget && $budget->isActive();
    }

    private function lockCenter(int $centerId): void
    {
        CenterBudget::query()->where('center_id', $centerId)->lockForUpdate()->first();
    }
}
