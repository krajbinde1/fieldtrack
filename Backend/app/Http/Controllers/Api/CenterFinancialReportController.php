<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CenterFinancialReportsPdfController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CenterFinancialReportController extends Controller
{
    public function __construct(private readonly CenterFinancialReportService $reports) {}

    public function show(Request $request): JsonResponse
    {
        return $this->ok($this->reports->board(
            $this->user($request),
            $request->integer('center_id') ?: null,
            $request->query('period'),
            $request->query('from'),
            $request->query('to'),
        ));
    }

    public function paid(Request $request): JsonResponse
    {
        $classification = $request->query('classification');
        if (in_array($classification, ['asset', 'operating'], true)) {
            return $this->ok([
                'rows' => $this->reports->paidTransactions(
                    $this->user($request),
                    $request->integer('center_id') ?: null,
                    (string) $classification,
                    $request->query('period'),
                    $request->query('from'),
                    $request->query('to'),
                ),
            ]);
        }

        return $this->ok($this->reports->paidBreakdown(
            $this->user($request),
            $request->integer('center_id') ?: null,
            $request->query('period'),
            $request->query('from'),
            $request->query('to'),
        ));
    }

    public function ledger(Request $request): JsonResponse
    {
        $ledger = $this->reports->ledger($this->user($request), $request->all() + ['exclude_fund_interest' => true]);
        unset($ledger['all_rows']);

        return $this->ok($ledger);
    }

    public function principal(Request $request): JsonResponse
    {
        return $this->ok($this->reports->principalReconciliation(
            $this->user($request),
            $request->integer('center_id'),
            $request->query('as_of'),
        ));
    }

    public function pdf(Request $request): Response
    {
        return app(CenterFinancialReportsPdfController::class)->pdf($request);
    }

    public function excel(Request $request): Response
    {
        return app(CenterFinancialReportsPdfController::class)->excel($request);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->reports->canView($user), 403);

        return $user;
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }
}
