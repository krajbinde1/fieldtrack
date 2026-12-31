<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BudgetWithdrawalRequest;
use App\Models\CenterBudgetReversal;
use App\Models\CenterBudgetWithdrawal;
use App\Models\CenterFundCredit;
use App\Models\FundRaiseRequest;
use App\Models\User;
use App\Services\Budget\CenterBudgetReportService;
use App\Services\Budget\CenterBudgetService;
use App\Services\Finance\CenterIncomeAttachmentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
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

    public function showCredit(Request $request, CenterFundCredit $centerFundCredit): JsonResponse
    {
        return $this->ok($this->budgets->creditDetail($this->user($request), $centerFundCredit));
    }

    public function acknowledgeCredit(Request $request, CenterFundCredit $centerFundCredit): JsonResponse
    {
        return $this->ok($this->budgets->acknowledgeFundCredit($this->user($request), $centerFundCredit, $request->all()));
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

    public function previewReturn(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        return $this->ok($this->budgets->previewReturn(
            $this->user($request),
            $centerId,
            (string) $request->input('amount', '0'),
            $request->input('return_date') ?: $request->input('withdrawn_on'),
            $request->input('fund_id') ?: $request->input('center_fund_credit_id') ?: $request->input('selected_fund_id'),
        ));
    }

    public function showReturn(Request $request, CenterBudgetWithdrawal $centerBudgetWithdrawal): JsonResponse
    {
        return $this->ok($this->budgets->returnDetail($this->user($request), $centerBudgetWithdrawal));
    }

    public function acknowledgeReturn(Request $request, CenterBudgetWithdrawal $centerBudgetWithdrawal): JsonResponse
    {
        return $this->ok($this->budgets->acknowledgeFundReturn($this->user($request), $centerBudgetWithdrawal, $request->all()));
    }

    public function storeReturn(Request $request): JsonResponse
    {
        return $this->ok($this->budgets->returnFund($this->user($request), $request->all()), 201);
    }

    public function paidExpenses(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        return $this->ok($this->budgets->paidExpenseDetail(
            $this->user($request),
            $centerId,
            $request->query('from'),
            $request->query('to'),
        ));
    }

    public function ledger(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');

        if ($request->boolean('unified')) {
            return $this->ok($this->budgets->unifiedLedger($this->user($request), $centerId, [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'transaction_type' => $request->query('transaction_type'),
                'fund_reference' => $request->query('fund_reference') ?: $request->query('reference'),
                'fund_status' => $request->query('fund_status'),
                'review_status' => $request->query('review_status'),
            ]));
        }

        return $this->ok($this->budgets->ledger(
            $this->user($request),
            $centerId,
            $request->query('from'),
            $request->query('to'),
            $request->query('transaction_type'),
            $request->query('reference'),
            $request->query('review_status'),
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

    public function ledgerPdf(Request $request): Response
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');
        if ($request->boolean('unified')) {
            $ledger = $this->budgets->unifiedLedger($this->user($request), $centerId, [
                'from' => $request->query('from'),
                'to' => $request->query('to'),
                'transaction_type' => $request->query('transaction_type'),
                'fund_reference' => $request->query('fund_reference') ?: $request->query('reference'),
                'fund_status' => $request->query('fund_status'),
                'review_status' => $request->query('review_status'),
            ]);
            $pdf = Pdf::loadView('budget.unified-ledger-report', [
                'entries' => $ledger['entries'],
                'periodTotals' => $ledger['period_totals'],
                'current' => $ledger['current'],
                'filters' => $ledger['filters'],
                'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
            ])->setPaper('a4', 'landscape');

            return $pdf->download('center-budget-ledger.pdf');
        }

        $ledger = $this->budgets->ledger(
            $this->user($request),
            $centerId,
            $request->query('from'),
            $request->query('to'),
            $request->query('transaction_type'),
            $request->query('reference'),
            $request->query('review_status'),
        );
        $pdf = Pdf::loadView('budget.ledger-report', [
            'entries' => $ledger['entries'],
            'summary' => $ledger['summary'],
            'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('center-budget-ledger.pdf');
    }

    public function interestPdf(Request $request): Response
    {
        $centerId = $request->integer('center_id');
        abort_unless($centerId > 0, 422, 'Select a center.');
        $statement = $this->budgets->interestStatement(
            $this->user($request),
            $centerId,
            $request->query('as_of') ?: $request->query('to'),
            $request->query('from'),
        );
        $pdf = Pdf::loadView('budget.interest-report', [
            'summary' => $statement['summary'],
            'lots' => $statement['lots'],
            'history' => $statement['history'] ?? [],
            'generatedAt' => now('Asia/Kolkata')->toDateTimeString(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('center-budget-interest.pdf');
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
