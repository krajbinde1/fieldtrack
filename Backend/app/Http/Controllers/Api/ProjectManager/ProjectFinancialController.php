<?php

namespace App\Http\Controllers\Api\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\Scheme;
use App\Models\User;
use App\Services\Finance\ProjectFinancialOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectFinancialController extends Controller
{
    public function __construct(private readonly ProjectFinancialOverviewService $finance) {}

    public function overview(Request $request, Scheme $scheme): JsonResponse
    {
        abort_unless($request->user() instanceof User, 403);

        return response()->json([
            'success' => true,
            'data' => $this->finance->overview(
                $request->user(),
                (int) $scheme->id,
                $request->query('period'),
                $request->query('from'),
                $request->query('to'),
            ),
        ]);
    }
}