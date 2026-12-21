<?php

namespace App\Services\Vendors;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VendorLedgerService
{
    public function __construct(private readonly VendorService $vendors) {}

    /**
     * @return array{approved_total: float, paid_total: float, outstanding: float}
     */
    public function summaryForVendor(User $user, Vendor $vendor, ?int $centerId = null): array
    {
        $claims = $this->vendorClaimsQuery($user, $vendor->id, $centerId);
        $approvedTotal = (float) (clone $claims)
            ->whereIn('status', [ExpenseClaimStatus::Approved->value, ExpenseClaimStatus::PendingFinal->value])
            ->sum('total_amount');
        $paidTotal = (float) ExpensePayment::query()
            ->whereIn('expense_claim_id', (clone $claims)->select('id'))
            ->sum('amount');
        $outstanding = (float) (clone $claims)
            ->whereIn('status', [ExpenseClaimStatus::Approved->value, ExpenseClaimStatus::PendingFinal->value])
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->sum('total_amount');

        return [
            'approved_total' => round($approvedTotal, 2),
            'paid_total' => round($paidTotal, 2),
            'outstanding' => round($outstanding, 2),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function outstandingRows(User $user, ?int $centerId = null, ?int $vendorId = null): Collection
    {
        $centerIds = $this->vendors->visibleCenterIdsForReports($user);
        if ($centerIds === []) {
            return collect();
        }

        $query = ExpenseClaim::query()
            ->with(['vendor:id,name', 'center:id,name'])
            ->where('payment_type', ExpensePaymentType::VendorPayment->value)
            ->whereIn('status', [ExpenseClaimStatus::Approved->value, ExpenseClaimStatus::PendingFinal->value])
            ->where('payment_status', ExpensePaymentStatus::Unpaid->value)
            ->whereIn('center_id', $centerIds)
            ->whereHas('approvals', fn (Builder $q): Builder => $q->where('level', 3)->where('action', 'approved'));

        if ($centerId !== null) {
            $query->where('center_id', $centerId);
        }
        if ($vendorId !== null) {
            $query->where('vendor_id', $vendorId);
        }

        return $query->orderByDesc('final_approved_at')->orderByDesc('id')->get()->map(
            fn (ExpenseClaim $claim): array => [
                'expense_claim_id' => $claim->id,
                'claim_number' => $claim->claimNumber(),
                'center_id' => $claim->center_id,
                'center_name' => $claim->center?->name,
                'vendor_id' => $claim->vendor_id,
                'vendor_name' => $claim->vendor?->name,
                'amount' => (float) $claim->total_amount,
                'expense_classification' => $claim->expense_classification?->value,
                'submitted_at' => $claim->submitted_at?->toIso8601String(),
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function paymentHistory(User $user, Vendor $vendor, ?int $centerId = null, int $limit = 50): array
    {
        $claimIds = $this->vendorClaimsQuery($user, $vendor->id, $centerId)->select('id');

        return ExpensePayment::query()
            ->with(['claim:id,center_id,vendor_id,claim_number', 'claim.center:id,name'])
            ->whereIn('expense_claim_id', $claimIds)
            ->orderByDesc('paid_on')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (ExpensePayment $payment): array => [
                'expense_claim_id' => $payment->expense_claim_id,
                'claim_number' => $payment->claim?->claimNumber(),
                'center_name' => $payment->claim?->center?->name,
                'amount' => (float) $payment->amount,
                'payment_mode' => $payment->payment_mode,
                'reference_number' => $payment->reference_number,
                'paid_on' => $payment->paid_on,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ])
            ->all();
    }

    private function vendorClaimsQuery(User $user, int $vendorId, ?int $centerId): Builder
    {
        $centerIds = $this->vendors->visibleCenterIdsForReports($user);
        if ($centerIds === []) {
            return ExpenseClaim::query()->whereRaw('1 = 0');
        }

        $query = ExpenseClaim::query()
            ->where('vendor_id', $vendorId)
            ->where('payment_type', ExpensePaymentType::VendorPayment->value)
            ->whereIn('center_id', $centerIds)
            ->whereHas('approvals', fn (Builder $q): Builder => $q->where('level', 3)->where('action', 'approved'));

        if ($centerId !== null) {
            $query->where('center_id', $centerId);
        }

        return $query;
    }
}