<?php

namespace App\Http\Controllers\Api\ProjectManager;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProjectManagerProjectController extends Controller
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user() instanceof User, 403);

        $rows = $this->access->schemeQuery($request->user())
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'is_active']);

        return response()->json(['success' => true, 'data' => $rows]);
    }
}