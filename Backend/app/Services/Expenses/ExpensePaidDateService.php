<?php

namespace App\Services\Expenses;

use App\Models\ExpenseClaim;
use App\Models\ExpensePaidDateAudit;
use App\Models\IncomeAdjustmentLine;
use App\Models\IncomeAdjustmentReversal;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExpensePaidDateService
{
    public function __construct(
        private readonly ExpenseInterestCalculator $calculator,
        private readonly ExpenseInterestAccess $access,
    ) {}

    public function assertPayableDate(string $date): string
    {
        $parsed = $this->parseDate($date);
        if ($parsed > AttendanceCalendar::today()->toDateString()) {
            throw ValidationException::withMessages([
                'paid_on' => 'The actual paid date cannot be in the future.',
            ]);
        }

        return $parsed;
    }

    public function verifyOnPayment(ExpenseClaim $claim, User $user, string $paidOn): void
    {
        $date = $this->assertPayableDate($paidOn);
        $claim->update([
            'actual_paid_date' => $date,
            'paid_date_verified_at' => now(),
            'paid_date_verified_by' => $user->id,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function paidClaims(User $user, ?int $centerId = null): array
    {
        abort_unless($this->access->canView($user), 403);
        $centerIds = $this->access->centerIds($user);
        if ($centerId !== null) {
            $this->access->assertCenter($user, $centerId);
            $centerIds = [$centerId];
        }

        return ExpenseClaim::query()
            ->with(['center', 'payment', 'items'])
            ->whereIn('center_id', $centerIds === [] ? [-1] : $centerIds)
            ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
            ->orderBy('center_id')
            ->orderBy('id')
            ->get()
            ->map(function (ExpenseClaim $claim): array {
                $statement = $this->calculator->statement($claim);

                return [
                    'id' => $claim->id,
                    'claim_number' => $claim->claim_number,
                    'center_id' => $claim->center_id,
                    'center_name' => $claim->center?->name,
                    'title' => $statement['title'],
                    'original_paid_amount' => $statement['original_paid_amount'],
                    'recorded_paid_date' => $statement['recorded_paid_date'],
                    'actual_paid_date' => $statement['actual_paid_date'],
                    'paid_date_verified' => $statement['paid_date_verified'],
                    'interest_status' => $statement['interest_status'],
                    'interest_status_label' => $statement['interest_status_label'],
                    'payment_type_label' => $statement['payment_type_label'],
                ];
            })
            ->values()
            ->all();
    }

    public function update(User $user, ExpenseClaim $claim, string $actualPaidDate, string $reason): ExpenseClaim
    {
        abort_unless($this->access->canRecord($user), 403);
        $this->access->assertCenter($user, (int) $claim->center_id);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Enter a reason for the paid date correction.']);
        }
        $date = $this->assertPayableDate($actualPaidDate);

        return DB::transaction(function () use ($user, $claim, $date, $reason): ExpenseClaim {
            $claim = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
            if (! $this->calculator->isPaid($claim)) {
                throw ValidationException::withMessages(['paid_date' => 'Only a paid expense can have an actual paid date.']);
            }
            $this->assertCompatibleWithAdjustments($claim, $date);
            $previous = $claim->actual_paid_date?->toDateString();
            ExpensePaidDateAudit::query()->create([
                'expense_claim_id' => $claim->id,
                'previous_paid_date' => $previous,
                'actual_paid_date' => $date,
                'reason' => $reason,
                'updated_by' => $user->id,
                'updated_at' => now(),
            ]);
            $claim->update([
                'actual_paid_date' => $date,
                'paid_date_verified_at' => now(),
                'paid_date_verified_by' => $user->id,
            ]);

            return $claim->fresh();
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(User $user, ExpenseClaim $claim): array
    {
        abort_unless($this->access->canView($user), 403);
        $this->access->assertCenter($user, (int) $claim->center_id);

        return ExpensePaidDateAudit::query()
            ->with('updatedBy')
            ->where('expense_claim_id', $claim->id)
            ->orderBy('id')
            ->get()
            ->map(fn (ExpensePaidDateAudit $audit): array => [
                'id' => $audit->id,
                'previous_paid_date' => $audit->previous_paid_date?->toDateString(),
                'actual_paid_date' => $audit->actual_paid_date?->toDateString(),
                'reason' => $audit->reason,
                'updated_by' => $audit->updatedBy?->name,
                'updated_at' => $audit->updated_at?->timezone(AttendanceCalendar::TIMEZONE)->toDateTimeString(),
            ])
            ->values()
            ->all();
    }

    private function assertCompatibleWithAdjustments(ExpenseClaim $claim, string $date): void
    {
        $lines = IncomeAdjustmentLine::query()
            ->where('expense_claim_id', $claim->id)
            ->get();
        foreach ($lines as $line) {
            $reversed = IncomeAdjustmentReversal::query()
                ->where('income_adjustment_line_id', $line->id)
                ->where('status', 'executed')
                ->exists();
            if ($reversed) {
                continue;
            }
            if ($line->effective_date !== null && $date > $line->effective_date->toDateString()) {
                throw ValidationException::withMessages([
                    'actual_paid_date' => 'This paid date is after an existing income adjustment. Reconcile the adjustment before correcting the date.',
                ]);
            }
        }
    }

    private function parseDate(string $date): string
    {
        try {
            return Carbon::parse($date, AttendanceCalendar::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['paid_on' => 'Enter a valid paid date.']);
        }
    }
}
