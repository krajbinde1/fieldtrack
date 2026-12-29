<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Expenses\ExpenseInterestAccess;
use App\Services\Expenses\ExpensePaidDateService;
use App\Services\Expenses\IncomeAdjustmentService;
use App\Services\Finance\CenterIncomeAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ExpenseInterestController extends Controller
{
    public function __construct(
        private readonly ExpenseInterestAccess $access,
        private readonly ExpensePaidDateService $paidDates,
        private readonly IncomeAdjustmentService $adjustments,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->access->canView($user), 403);

        return response()->json([
            'success' => true,
            'data' => $this->adjustments->dashboard(
                $user,
                $request->integer('center_id') ?: null,
                $request->query('as_of'),
            ),
        ]);
    }

    public function paidDates(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->paidDates->paidClaims($this->user($request), $request->integer('center_id') ?: null),
        ]);
    }

    public function updatePaidDate(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $data = $request->validate([
            'actual_paid_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $claim = $this->paidDates->update($this->user($request), $expenseClaim, $data['actual_paid_date'], $data['reason']);

        return response()->json(['success' => true, 'data' => [
            'id' => $claim->id,
            'actual_paid_date' => $claim->actual_paid_date?->toDateString(),
            'paid_date_verified_at' => $claim->paid_date_verified_at?->toDateTimeString(),
        ]]);
    }

    public function paidDateHistory(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->paidDates->history($this->user($request), $expenseClaim),
        ]);
    }

    public function incomes(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->incomeSummary(
                $this->user($request),
                $request->integer('center_id') ?: null,
                $request->query('as_of'),
            ),
        ]);
    }

    public function storeIncome(Request $request): JsonResponse
    {
        if ($request->hasFile('documents') && $request->file('documents') instanceof UploadedFile) {
            $request->files->set('documents', [$request->file('documents')]);
        }
        $data = $request->validate([
            'center_id' => ['required', 'integer'],
            'amount' => ['required'],
            'income_date' => ['required', 'date'],
            'source' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            ...CenterIncomeAttachmentService::fileRules(),
        ]);
        $files = $request->file('documents', []);
        $documents = is_array($files) ? array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile)) : [];

        return response()->json([
            'success' => true,
            'data' => $this->adjustments->recordIncome($this->user($request), $data, $documents),
        ], 201);
    }

    public function eligible(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        return response()->json([
            'success' => true,
            'data' => $this->adjustments->eligibleExpenses($this->user($request), $centerId, $request->query('as_of')),
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->preview($this->user($request), $request->all()),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->confirm($this->user($request), $request->all()),
        ], 201);
    }

    public function history(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->history($this->user($request), $request->integer('center_id') ?: null),
        ]);
    }

    public function requestReversal(Request $request): JsonResponse
    {
        $data = $request->validate([
            'line_id' => ['required', 'integer'],
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->adjustments->requestReversal($this->user($request), (int) $data['line_id'], $data['effective_date'], $data['reason']),
        ], 201);
    }

    public function authorizeReversal(Request $request, int $reversal): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->authorizeReversal($this->user($request), $reversal),
        ]);
    }

    public function executeReversal(Request $request, int $reversal): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->adjustments->executeReversal($this->user($request), $reversal),
        ]);
    }

    public function changeRate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'monthly_rate' => ['required'],
            'effective_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->adjustments->changeRate($this->user($request), (string) $data['monthly_rate'], $data['effective_date'], $data['reason']),
        ], 201);
    }

    public function centers(Request $request): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->access->canView($user), 403);
        $ids = $this->access->centerIds($user);
        $centers = \App\Models\Center::query()
            ->whereIn('id', $ids === [] ? [-1] : $ids)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['success' => true, 'data' => $centers]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
