<?php

namespace App\Services\Budget;

use App\Models\Center;
use App\Models\CenterFundCredit;
use App\Models\User;
use App\Support\BudgetPaymentReference;
use App\Support\Money;

final class CenterBudgetReportService
{
    public function __construct(
        private readonly CenterBudgetAccess $access,
        private readonly CenterBudgetCalculator $calculator,
        private readonly CenterBudgetLedger $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function report(User $user, array $filters = []): array
    {
        $this->access->assertView($user);
        $from = isset($filters['from']) && $filters['from'] !== '' ? $this->calculator->businessDate((string) $filters['from']) : null;
        $to = $this->calculator->businessDate(isset($filters['to']) && $filters['to'] !== '' ? (string) $filters['to'] : ($filters['as_of'] ?? null));
        $centerId = isset($filters['center_id']) ? (int) $filters['center_id'] : null;
        $ids = $centerId ? [$centerId] : $this->access->centerIds($user);
        if ($centerId) {
            $this->access->assertCenter($user, $centerId);
        }
        $rows = [];
        $totals = [
            'opening_budget' => '0.00',
            'company_fund_credits' => '0.00',
            'income_received' => '0.00',
            'paid_expenses' => '0.00',
            'reserved_budget' => '0.00',
            'withdrawals' => '0.00',
            'closing_available_budget' => '0.00',
            'outstanding_principal' => '0.00',
            'interest_accrued_period' => '0.00',
            'outstanding_accrued_interest' => '0.00',
        ];
        foreach ($ids as $id) {
            $closing = $this->calculator->snapshot($id, $to);
            $openingDate = $from ? $this->calculator->businessDate(\Illuminate\Support\Carbon::parse($from)->subDay()->toDateString()) : null;
            $opening = $openingDate ? $this->calculator->snapshot($id, $openingDate) : [
                'available_budget' => $closing['opening_available_budget'],
                'total_accrued_interest' => $closing['opening_accrued_interest'],
            ];
            $periodInterest = Money::sub($closing['total_accrued_interest'], $opening['total_accrued_interest'] ?? '0.00');
            if (Money::compare($periodInterest, '0.00') < 0) {
                $periodInterest = '0.00';
            }
            $row = [
                'center_id' => $id,
                'center_name' => Center::query()->whereKey($id)->value('name'),
                'opening_budget' => $opening['available_budget'] ?? '0.00',
                'company_fund_credits' => $closing['total_company_fund_credited'],
                'income_received' => $closing['total_income_received'],
                'paid_expenses' => $closing['total_paid_expenses'],
                'reserved_budget' => $closing['reserved_budget'],
                'withdrawals' => $closing['total_withdrawal_to_company'],
                'closing_available_budget' => $closing['available_budget'],
                'outstanding_principal' => $closing['outstanding_company_principal'],
                'interest_accrued_period' => $periodInterest,
                'outstanding_accrued_interest' => $closing['outstanding_accrued_interest'],
            ];
            $rows[] = $row;
            foreach ($totals as $key => $value) {
                $totals[$key] = Money::add($value, $row[$key]);
            }
        }

        $credits = CenterFundCredit::query()
            ->whereIn('center_id', $ids === [] ? [-1] : $ids)
            ->when($from, fn ($query) => $query->whereDate('credited_on', '>=', $from))
            ->whereDate('credited_on', '<=', $to)
            ->whereNull('reversed_at')
            ->orderBy('credited_on')
            ->orderBy('id')
            ->get()
            ->map(fn (CenterFundCredit $credit): array => [
                'reference' => $credit->reference,
                'credited_on' => $credit->credited_on?->toDateString(),
                'payment_mode' => $credit->payment_mode,
                'utr' => $credit->utr,
                'utr_display' => BudgetPaymentReference::display($credit->utr, $credit->payment_mode),
                'amount' => $credit->amount,
                'center_id' => $credit->center_id,
            ])
            ->all();

        return [
            'from' => $from,
            'to' => $to,
            'as_of' => $to,
            'rows' => $rows,
            'totals' => $totals,
            'credits' => $credits,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function csv(User $user, array $filters = []): string
    {
        $report = $this->report($user, $filters);
        $lines = ['Center,Opening Budget,Company Fund Credits,Income Received,Paid Expenses,Reserved Budget,Withdrawals,Closing Available Budget,Outstanding Principal,Interest Accrued Period,Outstanding Accrued Interest'];
        foreach ($report['rows'] as $row) {
            $lines[] = implode(',', [
                '"'.str_replace('"', '""', (string) $row['center_name']).'"',
                $row['opening_budget'],
                $row['company_fund_credits'],
                $row['income_received'],
                $row['paid_expenses'],
                $row['reserved_budget'],
                $row['withdrawals'],
                $row['closing_available_budget'],
                $row['outstanding_principal'],
                $row['interest_accrued_period'],
                $row['outstanding_accrued_interest'],
            ]);
        }

        $lines[] = '';
        $lines[] = 'Fund Credit Reference,Date,UTR,Mode,Amount';
        foreach ($report['credits'] ?? [] as $credit) {
            $lines[] = implode(',', [
                '"'.str_replace('"', '""', (string) $credit['reference']).'"',
                $credit['credited_on'],
                '"'.str_replace('"', '""', (string) ($credit['utr_display'] ?? '-')).'"',
                '"'.str_replace('"', '""', (string) ($credit['payment_mode'] ?? '')).'"',
                $credit['amount'],
            ]);
        }

        return implode("\n", $lines)."\n";
    }
}
