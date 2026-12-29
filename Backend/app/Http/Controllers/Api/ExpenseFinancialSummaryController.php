<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Expenses\ExpenseFinancialReportService;
use App\Services\Expenses\ExpenseInterestAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpenseFinancialSummaryController extends Controller
{
    public function __construct(
        private readonly ExpenseFinancialReportService $reports,
        private readonly ExpenseInterestAccess $access,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->canView($user), 403);

        $filters = [
            'scheme_id' => $request->integer('scheme_id') ?: null,
            'center_id' => $request->integer('center_id') ?: null,
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'as_of' => $request->query('as_of'),
            'payment_status' => $request->query('payment_status'),
            'category' => $request->query('category'),
            'interest_status' => $request->query('interest_status'),
            'income_from' => $request->query('income_from'),
            'income_to' => $request->query('income_to'),
        ];
        if (! empty($filters['center_id'])) {
            $this->access->assertCenter($user, (int) $filters['center_id']);
        }

        $built = $this->reports->build($user, 'item_wise', $filters);
        $summary = $this->reports->summary($user, 'item_wise', $filters);
        $rows = [];
        foreach ($built['rows'] as $row) {
            $rows[] = [
                'claim_number' => $row[0] ?? '',
                'center' => $row[1] ?? '',
                'expense_date' => $row[4] ?? '',
                'actual_paid_date' => $row[5] ?? '',
                'original_amount' => $row[6] ?? '',
                'accrued_interest' => $row[7] ?? '',
                'total_including_interest' => $row[8] ?? '',
                'interest_status' => $row[9] ?? '',
                'payment_status' => $row[13] ?? '',
                'expense_claim_id' => (int) ($row[14] ?? 0),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'rows' => $rows,
                'totals' => $built['totals'],
                'as_of' => $built['as_of'] ?? $summary['as_of'] ?? null,
            ],
        ]);
    }
}
