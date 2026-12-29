<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BudgetWithdrawalRequest;
use App\Models\CenterBudgetReversal;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\Budget\CenterBudgetReportService;
use App\Services\Budget\CenterBudgetService;
use App\Services\Finance\CenterIncomeAttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CenterBudgetController extends Controller
{
    public function __construct(
        private readonly CenterBudgetService $budgets,
        private readonly CenterBudgetReportService $reports,
    ) {}

    public function dashboard(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->dashboard(
            $this->user($request),
            $request->integer('center_id') ?: null,
            $request->query('as_of'),
        ));
    }

    public function requests(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->requests($this->user($request), $request->integer('center_id') ?: null));
    }

    public function showRequest(Request $request, FundRaiseRequest $fundRaiseRequest): JsonResponse
    {
        return $this->ok($this->budgets->requestDetail($this->user($request), $fundRaiseRequest));
    }

    public function storeRequest(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->requestFunds($this->user($request), $request->all()), 201);
    }

    public function coordinatorReview(Request $request, FundRaiseRequest $fundRaiseRequest): JsonResponse
    {
        return $this->ok($this->budgets->coordinatorReview($this->user($request), $fundRaiseRequest, $request->all()));
    }

    public function directorDecide(Request $request, FundRaiseRequest $fundRaiseRequest): JsonResponse
    {
        return $this->ok($this->budgets->directorDecide($this->user($request), $fundRaiseRequest, $request->all()));
    }

    public function credits(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->credits($this->user($request), $request->integer('center_id') ?: null));
    }

    public function storeCredit(Request $request): JsonResponse
    {
        if ($request->hasFile('documents') && $request->file('documents') instanceof UploadedFile) {
            $request->files->set('documents', [$request->file('documents')]);
        }
        $files = $request->file('documents', []);
        $documents = is_array($files) ? array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile)) : [];

        return $this->ok($this->budgets->creditFund($this->user($request), $request->all(), $documents), 201);
    }

    public function authorizations(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->directAuthorizations($this->user($request), $request->integer('center_id') ?: null));
    }

    public function storeAuthorization(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->authorizeDirectFund($this->user($request), $request->all()), 201);
    }

    public function incomes(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->incomes($this->user($request), $request->integer('center_id') ?: null));
    }

    public function storeIncome(Request $request): JsonResponse
    {
        if ($request->hasFile('documents') && $request->file('documents') instanceof UploadedFile) {
            $request->files->set('documents', [$request->file('documents')]);
        }
        $files = $request->file('documents', []);
        $documents = is_array($files) ? array_values(array_filter($files, fn ($file) => $file instanceof UploadedFile)) : [];

        return $this->ok($this->budgets->recordIncome($this->user($request), $request->all(), $documents), 201);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->withdrawalRequests($this->user($request), $request->integer('center_id') ?: null));
    }

    public function storeWithdrawal(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->requestWithdrawal($this->user($request), $request->all()), 201);
    }

    public function approveWithdrawal(Request $request, BudgetWithdrawalRequest $budgetWithdrawalRequest): JsonResponse
    {
        return $this->ok($this->budgets->approveWithdrawal($this->user($request), $budgetWithdrawalRequest, $request->all()));
    }

    public function executeWithdrawal(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->executeWithdrawal($this->user($request), $request->all()), 201);
    }

    public function ledger(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        return $this->ok($this->budgets->ledger(
            $this->user($request),
            $centerId,
            $request->query('from'),
            $request->query('to'),
            $request->query('transaction_type'),
            $request->query('reference'),
        ));
    }

    public function interest(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        return $this->ok($this->budgets->interestStatement(
            $this->user($request),
            $centerId,
            $request->query('as_of') ?: $request->query('to'),
            $request->query('from'),
        ));
    }

    public function reports(Request $request): JsonResponse
    {
        return $this->ok($this->reports->report($this->user($request), $request->all()));
    }

    public function export(Request $request): StreamedResponse
    {
        $csv = $this->reports->csv($this->user($request), $request->all());

        return response()->streamDownload(function () use ($csv): void {
            echo $csv;
        }, 'center-budget-report.csv', ['Content-Type' => 'text/csv']);
    }

    public function reconciliation(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->reconciliation($this->user($request), $request->integer('center_id') ?: null));
    }

    public function saveOpening(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->saveOpeningBalance($this->user($request), $request->all()));
    }

    public function verifyOpening(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->verifyOpeningBalance($this->user($request), $request->integer('center_id')));
    }

    public function activate(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->activateCenter(
            $this->user($request),
            $request->integer('center_id'),
            (string) $request->input('note', 'Authorized activation'),
        ));
    }

    public function requestReversal(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->requestReversal($this->user($request), $request->all()), 201);
    }

    public function authorizeReversal(Request $request, CenterBudgetReversal $centerBudgetReversal): JsonResponse
    {
        return $this->ok($this->budgets->authorizeReversal($this->user($request), $centerBudgetReversal));
    }

    public function executeReversal(Request $request, CenterBudgetReversal $centerBudgetReversal): JsonResponse
    {
        return $this->ok($this->budgets->executeReversal($this->user($request), $centerBudgetReversal));
    }

    public function settleInterest(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->recordInterestSettlement($this->user($request), $request->all()), 201);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data], $status);
    }
}
