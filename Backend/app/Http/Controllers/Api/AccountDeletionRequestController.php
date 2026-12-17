<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountDeletionRequestController extends Controller
{
    public function __construct(private readonly AccountDeletionService $deletions) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'statement' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->deletions->submitFromApp($request->user(), $validated['statement'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Deletion request submitted for administrator review. The login is not deactivated by this request. Payroll, attendance, and financial records are not deleted.',
        ]);
    }
}
