<?php

namespace App\Http\Controllers\Api\Manager;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Services\EmployeeRouteTrackingService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Center Manager view-only route tracking.
 * Response shape matches Director route-tracking for shared mobile UI.
 */
class ManagerRouteTrackingController extends Controller
{
    public function __construct(
        private readonly EmployeeRouteTrackingService $routes,
        private readonly OrganizationAccessService $access,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
            'center_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'filter' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', 'string', 'max:20'],
            'active_only' => ['nullable', 'boolean'],
        ]);

        $centerId = $this->access->requestedCenterId($request);

        try {
            return response()->json($this->routes->list($request->user(), $validated + [
                'center_id' => $centerId,
            ]));
        } catch (\Throwable $e) {
            Log::error('Manager route-tracking index failed', [
                'message' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Unable to load route tracking.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function show(Request $request, Attendance $attendance): JsonResponse
    {
        return response()->json([
            'data' => $this->routes->detail($request->user(), $attendance),
        ]);
    }
}
