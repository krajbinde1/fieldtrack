<?php

namespace App\Http\Controllers\Api\Director;

use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\User;
use App\Services\Finance\CenterFinancialOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CenterFinancialController extends Controller
{
    public function __construct(private readonly CenterFinancialOverviewService $finance) {}

    public function overview(Request $request, Center $center): JsonResponse
    {
        abort_unless($request->user() instanceof User, 403);

        return response()->json([
            'success' => true,
            'data' => $this->finance->overview(
                $request->user(),
                (int) $center->id,
                $request->query('period'),
                $request->query('from'),
                $request->query('to'),
            ),
        ]);
    }

    public function transactions(Request $request, Center $center): JsonResponse
    {
        abort_unless($request->user() instanceof User, 403);
        $type = (string) $request->query('type', 'income');

        return response()->json([
            'success' => true,
            'data' => $this->finance->transactions(
                $request->user(),
                (int) $center->id,
                $type,
                $request->query('period'),
                $request->query('from'),
                $request->query('to'),
            ),
        ]);
    }
}