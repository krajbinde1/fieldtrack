<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\ExpensePayment;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\OrganizationAccessService;
use App\Services\Wallets\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceMobileController extends Controller
{
    public function dashboard(
        Request $request,
        ExpenseClaimService $expenses,
        WalletService $wallets,
        OrganizationAccessService $access,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user !== null && $user->isFinanceTeam(), 403);

        $payments = $expenses->financeDashboard($user);
        $wallet = $wallets->dashboard($user);
        $balances = collect($wallet['centers'])->keyBy('center_id');
        $paidByCenter = collect($payments['centers'])->keyBy('center_id');
        $pendingByCenter = $expenses->pendingPaymentQuery($user)
            ->reorder()
            ->select('center_id')
            ->selectRaw('count(*) as pending_count, coalesce(sum(total_amount), 0) as pending_amount')
            ->groupBy('center_id')
            ->get()
            ->keyBy(fn ($row): int => (int) $row->center_id);
        $ids = $access->visibleCenterIds($user);
        $centers = Center::query()
            ->when(is_array($ids), fn ($query) => $query->whereIn('id', $ids === [] ? [-1] : $ids))
            ->orderBy('name')
            ->get(['id', 'name', 'code']);

        return response()->json([
            'success' => true,
            'data' => [
                'assigned_centers' => $payments['assigned_centers'],
                'pending_count' => $payments['pending_count'],
                'pending_amount' => $payments['pending_amount'],
                'paid_count' => $payments['paid_count'],
                'paid_amount' => $payments['paid_amount'],
                'wallet_balance' => $wallet['current_balance'],
                'centers' => $centers->map(function (Center $center) use ($balances, $paidByCenter, $pendingByCenter): array {
                    $summary = $balances->get($center->id);
                    $paid = $paidByCenter->get($center->id);
                    $pending = $pendingByCenter->get($center->id);

                    return [
                        'center_id' => $center->id,
                        'center_name' => $center->name,
                        'center_code' => $center->code,
                        'wallet_balance' => is_array($summary) ? $summary['current_balance'] : '0.00',
                        'pending_count' => (int) ($pending->pending_count ?? 0),
                        'pending_amount' => number_format((float) ($pending->pending_amount ?? 0), 2, '.', ''),
                        'payments' => (int) (is_array($paid) ? $paid['payments'] : 0),
                        'paid_amount' => is_array($paid) ? $paid['amount'] : '0.00',
                    ];
                })->values(),
                'recent_payments' => $payments['recent']->map(function (ExpensePayment $payment): array {
                    $payment->loadMissing('claim.center');

                    return [
                        'id' => $payment->id,
                        'expense_claim_id' => $payment->expense_claim_id,
                        'claim_number' => $payment->claim?->claimNumber(),
                        'center_name' => $payment->claim?->center?->name,
                        'amount' => (string) $payment->amount,
                        'paid_on' => $payment->paid_on?->toDateString(),
                        'payment_mode' => (string) $payment->payment_mode,
                        'reference_number' => $payment->reference_number,
                        'remarks' => $payment->remarks,
                    ];
                })->values(),
            ],
        ]);
    }
}
