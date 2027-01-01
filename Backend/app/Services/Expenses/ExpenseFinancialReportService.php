<?php

namespace App\Services\Expenses;

use App\Enums\CenterExpenseCategory;
use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Models\ExpenseCategoryCatalog;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\OrganizationAccessService;
use App\Services\Vendors\VendorLedgerService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

class ExpenseFinancialReportService
{
    /** @var array<string, string>|null */
    private ?array $categoryOptionCache = null;

    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly VendorLedgerService $vendorLedger,
        private readonly ExpenseInterestCalculator $calculator,
        private readonly IncomeAdjustmentService $adjustments,
        private readonly ExpenseInterestAccess $interestAccess,
    ) {}

    /**
     * @param  array{center_id?: int|null, vendor_id?: int|null, classification?: string|null, payment_status?: string|null, from?: string|null, to?: string|null}  $filters
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    public function build(User $actor, string $report, array $filters): array
    {
        return match ($report) {
            'vendor_outstanding' => $this->vendorOutstanding($actor, $filters),
            'vendor_payments' => $this->vendorPayments($actor, $filters),
            'asset_expenses' => $this->classificationItems($actor, ExpenseClassification::Asset, $filters),
            'operating_expenses' => $this->classificationItems($actor, ExpenseClassification::Operating, $filters),
            'item_wise', 'all_expenses' => $this->itemWise($actor, $filters, 'All Expenses'),
            'interest' => app(ExpenseInterestReportService::class)->build($actor, $filters),
            default => $this->itemWise($actor, $filters, 'All Expenses'),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, columns: list<string>, rows: list<list<string>>, totals: list<string>}
     */
    private function vendorOutstanding(User $actor, array $filters): array
    {
        $rows = $this->vendorLedger->outstandingRows(
            $actor,
            isset($filters['center_id']) ? (int) $filters['center_id'] : null,
            isset($filters['vendor_id']) ? (int) $filters['vendor_id'] : null,
        );
        $body = $rows->map(fn (array $row): array => [
            $row['claim_number'],
            (string) ($row['center_name'] ?? '—'),
            (string) ($row['vendor_name'] ?? '—'),
            (string) ($row['expense_classification'] ?? '—'),
            $this->inr((float) $row['amount']),
        ])->all();
        $total = $this->inr($rows->sum(fn (array $r): float => (float) $r['amount']));

        return [
            'title' => 'Vendor Outstanding Report',
            'columns' => ['Claim', 'Center', 'Vendor', 'Expense Type', 'Outstanding (₹)'],
            'rows' => $body,
            'totals' => ['', '', '', 'Total outstanding', $total],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function vendorPayments(User $actor, array $filters): array
    {
        $centerIds = $this->visibleCenterIds($actor);
        $query = ExpensePayment::query()
            ->with(['claim.vendor:id,name', 'claim.center:id,name', 'claim:id,claim_number,vendor_id,center_id,payment_type'])
            ->whereHas('claim', function (Builder $claim) use ($centerIds, $filters): void {
                $claim->whereIn('center_id', $centerIds)
                    ->whereDoesntHave('walletTransaction')
                    ->whereNull('wallet_transaction_id');
                if (! empty($filters['center_id'])) {
                    $claim->where('center_id', (int) $filters['center_id']);
                }
                if (! empty($filters['vendor_id'])) {
                    $claim->where('vendor_id', (int) $filters['vendor_id']);
                }
            })
            ->when($filters['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('paid_on', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('paid_on', '<=', $d))
            ->orderByDesc('paid_on')
            ->orderByDesc('id');

        $payments = $query->get();
        $body = $payments->map(fn (ExpensePayment $p): array => [
            $p->claim?->claimNumber() ?? '—',
            $p->claim?->center?->name ?? '—',
            $p->claim?->vendor?->name ?? '—',
            $p->paid_on?->format('d-m-Y') ?? '—',
            $this->inr((float) $p->amount),
            (string) ($p->payment_mode ?? '—'),
            (string) ($p->reference_number ?? '—'),
        ])->all();
        $total = $this->inr((float) $payments->sum('amount'));

        return [
            'title' => 'Vendor Payment History',
            'columns' => ['Claim', 'Center', 'Vendor', 'Paid on', 'Amount (₹)', 'Mode', 'Reference'],
            'rows' => $body,
            'totals' => ['', '', '', '', $total, '', ''],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function classificationItems(User $actor, ExpenseClassification $classification, array $filters): array
    {
        $filters['classification'] = $classification->value;

        return $this->itemWise($actor, $filters, $classification->label().' Report');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function itemWise(User $actor, array $filters, ?string $title = null): array
    {
        $asOf = $this->calculator->businessDate(isset($filters['as_of']) ? (string) $filters['as_of'] : null);
        $items = $this->itemQuery($actor, $filters)
            ->with(['claim:id,claim_number,center_id,payment_type,payment_status,vendor_id,status,wallet_transaction_id,actual_paid_date,paid_date_verified_at,total_amount', 'claim.center:id,name', 'claim.vendor:id,name', 'claim.payment', 'claim.walletTransaction', 'claim.items'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->get()
            ->unique('id')
            ->values();

        $statements = [];
        $allocated = [];
        $original = '0.00';
        $accrued = '0.00';
        $body = [];
        foreach ($items as $item) {
            $claim = $item->claim;
            $interest = $this->itemInterest($item, $asOf, $statements, $allocated);
            if (! empty($filters['interest_status']) && $interest['interest_status'] !== $filters['interest_status']) {
                continue;
            }
            $original = Money::add($original, Money::decimal($item->amount));
            $accrued = Money::add($accrued, $interest['accrued_interest']);
            $body[] = [
                $claim?->claimNumber() ?? '—',
                $claim?->center?->name ?? '—',
                $item->expense_classification?->label() ?? '—',
                $this->categoryLabel($item),
                $item->expense_date?->format('d-m-Y') ?? '—',
                $interest['actual_paid_date'],
                $this->inr((float) $item->amount),
                $this->inr((float) $interest['accrued_interest']),
                $this->inr((float) $interest['total_including_interest']),
                $interest['interest_status_label'],
                (string) $item->description,
                $claim instanceof ExpenseClaim ? $claim->displayPaymentTypeLabel() : '—',
                $claim?->vendor?->name ?? '—',
                $claim instanceof ExpenseClaim ? $this->reportPaymentStatus($claim) : '—',
                $claim instanceof ExpenseClaim ? (string) $claim->id : '',
            ];
        }

        $including = Money::add($original, $accrued);

        return [
            'title' => $title ?? 'Item-wise Expense Report',
            'columns' => ['Claim', 'Center', 'Expense Type', 'Category', 'Expense Date', 'Actual Paid Date', 'Original Expense Amount', 'Accrued Interest', 'Total Amount Including Interest', 'Interest Status', 'Description', 'Payment Type', 'Vendor', 'Payment Status', 'View Expense'],
            'rows' => $body,
            'totals' => ['', '', '', '', '', 'Grand Total', $this->inr((float) $original), $this->inr((float) $accrued), $this->inr((float) $including), '', '', '', '', '', ''],
            'as_of' => $asOf,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function itemQuery(User $actor, array $filters): Builder
    {
        $centerIds = $this->visibleCenterIds($actor);
        $query = ExpenseItem::query()
            ->whereHas('claim', function (Builder $claim) use ($centerIds, $filters): void {
                $claim->whereIn('center_id', $centerIds)
                    ->whereNot('status', ExpenseClaimStatus::Draft->value)
                    ->where('status', '!=', ExpenseClaimStatus::Rejected->value)
                    ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals->where('action', 'rejected'));
                if (! empty($filters['center_id'])) {
                    $claim->where('center_id', (int) $filters['center_id']);
                }
                if (! empty($filters['scheme_id'])) {
                    $claim->where('scheme_id', (int) $filters['scheme_id']);
                }
                if (! empty($filters['payment_status'])) {
                    if ($filters['payment_status'] === ExpensePaymentStatus::Unpaid->value) {
                        $this->constrainFullyApprovedUnpaid($claim);
                    } else {
                        $claim->where('payment_status', $filters['payment_status']);
                    }
                }
                if (! empty($filters['vendor_id'])) {
                    $claim->where('vendor_id', (int) $filters['vendor_id']);
                }
                if (! empty($filters['payment_type'])) {
                    $type = (string) $filters['payment_type'];
                    $claim->where(function (Builder $inner) use ($type): void {
                        $inner->where(function (Builder $paid) use ($type): void {
                            $paid->whereIn('payment_status', [
                                ExpensePaymentStatus::Paid->value,
                                ExpensePaymentStatus::SettledViaWallet->value,
                            ]);
                            if ($type === ExpensePaymentType::Wallet->value) {
                                $paid->where(function (Builder $wallet): void {
                                    $wallet->whereNotNull('wallet_transaction_id')
                                        ->orWhereHas('walletTransaction');
                                })->whereDoesntHave('payment');
                            } elseif ($type === ExpensePaymentType::VendorPayment->value) {
                                $paid->whereHas('payment')
                                    ->whereNull('wallet_transaction_id')
                                    ->whereDoesntHave('walletTransaction');
                            } else {
                                $paid->where('payment_type', $type);
                            }
                        })->orWhere(function (Builder $open) use ($type): void {
                            $open->whereNotIn('payment_status', [
                                ExpensePaymentStatus::Paid->value,
                                ExpensePaymentStatus::SettledViaWallet->value,
                            ])->where('payment_type', $type);
                        });
                    });
                }
            })
            ->when($filters['classification'] ?? null, fn (Builder $q, $c) => $q->where('expense_classification', $c))
            ->when($filters['category'] ?? null, fn (Builder $q, $c) => $q->where('type', $c))
            ->when($filters['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('expense_date', '<=', $d));

        return $query;
    }

    /**
     * Summary cards use the same filtered rows as the report, counting each item or payment once.
     *
     * @param  array<string, mixed>  $filters
     * @return array{total_expenses: string, paid_amount: string, pending_payment: string, item_count: int}
     */
    public function summary(User $actor, string $report, array $filters): array
    {
        if ($report === 'interest') {
            return app(ExpenseInterestReportService::class)->build($actor, $filters)['summary'];
        }
        if (in_array($report, ['vendor_outstanding', 'vendor_payments'], true)) {
            $built = $this->build($actor, $report, $filters);
            $amountIndex = $report === 'vendor_payments' ? 4 : 4;
            $total = 0.0;
            foreach ($built['rows'] as $row) {
                $total += $this->parseInr((string) ($row[$amountIndex] ?? '0'));
            }

            return [
                'total_expenses' => $this->inr($total),
                'paid_amount' => $this->inr($report === 'vendor_payments' ? $total : 0),
                'pending_payment' => $this->inr($report === 'vendor_outstanding' ? $total : 0),
                'item_count' => count($built['rows']),
            ];
        }

        if ($report === 'asset_expenses') {
            $filters['classification'] = ExpenseClassification::Asset->value;
        } elseif ($report === 'operating_expenses') {
            $filters['classification'] = ExpenseClassification::Operating->value;
        }

        $items = $this->itemQuery($actor, $filters)
            ->with(['claim', 'claim.items', 'claim.payment', 'claim.walletTransaction'])
            ->get()
            ->unique('id')
            ->values();

        $asOf = $this->calculator->businessDate(isset($filters['as_of']) ? (string) $filters['as_of'] : null);
        $paid = '0.00';
        $pending = '0.00';
        $total = '0.00';
        $accrued = '0.00';
        $unverified = '0.00';
        $statements = [];
        $allocated = [];
        $kept = 0;
        $claimIds = [];
        foreach ($items as $item) {
            $item->loadMissing(['claim.items', 'claim.payment', 'claim.walletTransaction']);
            $interest = $this->itemInterest($item, $asOf, $statements, $allocated);
            if (! empty($filters['interest_status']) && $interest['interest_status'] !== $filters['interest_status']) {
                continue;
            }
            $kept++;
            $amount = Money::decimal($item->amount);
            $total = Money::add($total, $amount);
            $accrued = Money::add($accrued, $interest['accrued_interest']);
            $claim = $item->claim;
            $status = $claim?->payment_status;
            if ($status === ExpensePaymentStatus::Paid || $status === ExpensePaymentStatus::SettledViaWallet) {
                $paid = Money::add($paid, $amount);
            } elseif ($claim instanceof ExpenseClaim && $this->isFullyApprovedUnpaid($claim)) {
                $pending = Money::add($pending, $amount);
            }
            if ($claim instanceof ExpenseClaim) {
                $claimIds[$claim->id] = $claim;
            }
        }
        foreach ($claimIds as $claim) {
            $statement = $statements[$claim->id] ?? $this->calculator->statement($claim, $asOf);
            $unverified = Money::add($unverified, $statement['unverified_principal']);
        }

        $including = Money::add($total, $accrued);
        $income = ['total_income_received' => '0.00', 'total_adjusted_income' => '0.00'];
        $adjusted = '0.00';
        $active = '0.00';
        if ($this->interestAccess->canView($actor)) {
            $centerId = ! empty($filters['center_id']) ? (int) $filters['center_id'] : null;
            $income = $this->adjustments->incomeSummary(
                $actor,
                $centerId,
                $asOf,
                ! empty($filters['income_from']) ? (string) $filters['income_from'] : null,
                ! empty($filters['income_to']) ? (string) $filters['income_to'] : null,
            );
            foreach ($claimIds as $claim) {
                $statement = $statements[$claim->id] ?? $this->calculator->statement($claim, $asOf);
                $adjusted = Money::add($adjusted, $statement['adjusted_principal']);
                $active = Money::add($active, $statement['active_principal']);
            }
        }
        $outstanding = Money::sub(Money::add($paid, $accrued), $adjusted);

        return [
            'total_expenses' => $this->inr((float) $total),
            'total_original_expenses' => $this->inr((float) $total),
            'paid_amount' => $this->inr((float) $paid),
            'pending_payment' => $this->inr((float) $pending),
            'item_count' => $kept,
            'total_accrued_interest' => $this->inr((float) $accrued),
            'total_expenses_including_interest' => $this->inr((float) $including),
            'total_income_received' => $this->inr((float) ($income['total_income_received'] ?? 0)),
            'adjusted_principal' => $this->inr((float) $adjusted),
            'remaining_active_principal' => $this->inr((float) $active),
            'net_outstanding_including_interest' => $this->inr((float) $outstanding),
            'paid_date_verification_pending_amount' => $this->inr((float) $unverified),
            'as_of' => $asOf,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function categoryOptions(): array
    {
        if ($this->categoryOptionCache !== null) {
            return $this->categoryOptionCache;
        }

        $options = [];
        foreach (ExpenseCategoryCatalog::query()->orderBy('sort_order')->orderBy('label')->get(['code', 'label']) as $category) {
            $options[(string) $category->code] = (string) $category->label;
        }
        foreach (CenterExpenseCategory::options() + ExpenseType::options() as $code => $label) {
            $options[$code] ??= $label;
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->categoryOptionCache = $options;
    }

    /**
     * @param  array<int, array<string, mixed>>  $statements
     * @param  array<int, array{remaining_interest: string, remaining_amount: string}>  $allocated
     * @return array{actual_paid_date: string, accrued_interest: string, total_including_interest: string, interest_status: string, interest_status_label: string}
     */
    private function itemInterest(ExpenseItem $item, string $asOf, array &$statements, array &$allocated): array
    {
        $claim = $item->claim;
        $original = Money::decimal($item->amount);
        if (! $claim instanceof ExpenseClaim) {
            return [
                'actual_paid_date' => '—',
                'accrued_interest' => '0.00',
                'total_including_interest' => $original,
                'interest_status' => 'not_applicable',
                'interest_status_label' => '—',
            ];
        }

        $statements[$claim->id] ??= $this->calculator->statement($claim, $asOf);
        $statement = $statements[$claim->id];
        $paid = $claim->payment_status === ExpensePaymentStatus::Paid
            || $claim->payment_status === ExpensePaymentStatus::SettledViaWallet;
        $claimAmount = Money::decimal($claim->total_amount ?: $claim->items->sum('amount'));
        if (! isset($allocated[$claim->id])) {
            $allocated[$claim->id] = [
                'remaining_interest' => $statement['accrued_interest'],
                'remaining_amount' => $claimAmount,
            ];
        }
        $share = '0.00';
        if ($paid && Money::compare($allocated[$claim->id]['remaining_amount'], '0.00') > 0) {
            if (Money::compare($original, $allocated[$claim->id]['remaining_amount']) >= 0) {
                $share = $allocated[$claim->id]['remaining_interest'];
            } else {
                $share = Money::fromMinor((int) round(
                    Money::minor($statement['accrued_interest']) * Money::minor($original) / max(1, Money::minor($claimAmount))
                ));
            }
            $allocated[$claim->id]['remaining_interest'] = Money::sub($allocated[$claim->id]['remaining_interest'], $share);
            $allocated[$claim->id]['remaining_amount'] = Money::sub($allocated[$claim->id]['remaining_amount'], $original);
        }

        $paidDate = '—';
        if ($paid) {
            $paidDate = $statement['paid_date_verified']
                ? (string) ($statement['actual_paid_date'] ?? '—')
                : 'Paid Date Verification Pending';
        }

        return [
            'actual_paid_date' => $paidDate,
            'accrued_interest' => $share,
            'total_including_interest' => Money::add($original, $share),
            'interest_status' => $paid ? $statement['interest_status'] : 'not_applicable',
            'interest_status_label' => $paid ? $statement['interest_status_label'] : 'Not applicable',
        ];
    }

    private function constrainFullyApprovedUnpaid(Builder $claim): void
    {
        $claim->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->whereIn('status', [
                ExpenseClaimStatus::Approved->value,
                ExpenseClaimStatus::PendingFinal->value,
            ])
            ->whereDoesntHave('approvals', fn (Builder $approvals): Builder => $approvals->where('action', 'rejected'));
    }

    private function isFullyApprovedUnpaid(ExpenseClaim $claim): bool
    {
        return ! $claim->isFullyPaid()
            && $claim->payment_status === ExpensePaymentStatus::Unpaid
            && in_array($claim->status, [ExpenseClaimStatus::Approved, ExpenseClaimStatus::PendingFinal], true);
    }

    private function reportPaymentStatus(ExpenseClaim $claim): string
    {
        if ($claim->isFullyPaid()) {
            return 'Paid';
        }

        if ($claim->isPartiallyPaid()) {
            return 'Partially Paid';
        }

        return $this->isFullyApprovedUnpaid($claim) ? 'Pending Payment' : $claim->displayStatus();
    }

    private function categoryLabel(ExpenseItem $item): string
    {
        if ($item->type instanceof ExpenseType || $item->type instanceof CenterExpenseCategory) {
            return $item->type->label();
        }

        $code = (string) ($item->getRawOriginal('type') ?? '');
        if ($code === '') {
            return '—';
        }

        return $this->categoryOptions()[$code] ?? $code;
    }

    private function inr(float $amount): string
    {
        $formatter = new \NumberFormatter('en_IN', \NumberFormatter::DECIMAL);
        $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return '₹'.$formatter->format($amount);
    }

    private function parseInr(string $value): float
    {
        return (float) str_replace([',', '₹', ' '], '', $value);
    }

    /** @return list<int> */
    private function visibleCenterIds(User $actor): array
    {
        return $this->access->centerQuery($actor)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}