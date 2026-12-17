<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountDeletionRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $request->validate([
            'statement' => ['nullable', 'string', 'max:2000'],
        ]);

        AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'login_id' => (string) $user->login_id,
            'channel' => 'app',
            'statement' => $request->input('statement'),
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Deletion request submitted. An administrator will review it. Payroll, attendance, and financial records are not deleted automatically.',
        ]);
    }
}
