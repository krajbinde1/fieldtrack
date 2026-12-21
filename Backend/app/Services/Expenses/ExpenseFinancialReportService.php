<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseClassification;
use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use App\Services\OrganizationAccessService;
use App\Services\Vendors\VendorLedgerService;
use Illuminate\Database\Eloquent\Builder;

class ExpenseFinancialReportService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly VendorLedgerService $vendorLedger,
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
            'item_wise' => $this->itemWise($actor, $filters),
            default => $this->itemWise($actor, $filters),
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
            number_format((float) $row['amount'], 2, '.', ''),
        ])->all();
        $total = number_format($rows->sum(fn (array $r): float => (float) $r['amount']), 2, '.', '');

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
                $claim->where('payment_type', ExpensePaymentType::VendorPayment->value)
                    ->whereIn('center_id', $centerIds);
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
            $p->paid_on?->toDateString() ?? '—',
            number_format((float) $p->amount, 2, '.', ''),
            (string) ($p->payment_mode ?? '—'),
            (string) ($p->reference_number ?? '—'),
        ])->all();
        $total = number_format((float) $payments->sum('amount'), 2, '.', '');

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
        $items = $this->itemQuery($actor, $filters)
            ->with(['claim:id,claim_number,center_id,payment_type,payment_status,vendor_id,status', 'claim.center:id,name', 'claim.vendor:id,name'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->get();

        $body = $items->map(function (ExpenseItem $item): array {
            $claim = $item->claim;

            return [
                $claim?->claimNumber() ?? '—',
                $claim?->center?->name ?? '—',
                $item->expense_classification?->label() ?? '—',
                $item->type?->label() ?? (string) $item->type,
                $item->expense_date?->toDateString() ?? '—',
                number_format((float) $item->amount, 2, '.', ''),
                (string) $item->description,
                $claim?->payment_type?->label() ?? '—',
                $claim?->vendor?->name ?? '—',
                $claim?->payment_status?->label() ?? '—',
            ];
        })->all();

        $total = number_format((float) $items->sum(fn (ExpenseItem $i): float => (float) $i->amount), 2, '.', '');

        return [
            'title' => $title ?? 'Item-wise Expense Report',
            'columns' => ['Claim', 'Center', 'Expense Type', 'Category', 'Date', 'Amount (₹)', 'Description', 'Payment Type', 'Vendor', 'Payment Status'],
            'rows' => $body,
            'totals' => ['', '', '', '', '', $total, '', '', '', ''],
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
                    ->whereNot('status', ExpenseClaimStatus::Draft->value);
                if (! empty($filters['center_id'])) {
                    $claim->where('center_id', (int) $filters['center_id']);
                }
                if (! empty($filters['payment_status'])) {
                    $claim->where('payment_status', $filters['payment_status']);
                }
                if (! empty($filters['vendor_id'])) {
                    $claim->where('vendor_id', (int) $filters['vendor_id']);
                }
                if (! empty($filters['payment_type'])) {
                    $claim->where('payment_type', $filters['payment_type']);
                }
            })
            ->when($filters['classification'] ?? null, fn (Builder $q, $c) => $q->where('expense_classification', $c))
            ->when($filters['category'] ?? null, fn (Builder $q, $c) => $q->where('type', $c))
            ->when($filters['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('expense_date', '>=', $d))
            ->when($filters['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('expense_date', '<=', $d));

        return $query;
    }

    /** @return list<int> */
    private function visibleCenterIds(User $actor): array
    {
        return $this->access->centerQuery($actor)->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }
}