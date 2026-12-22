<?php

namespace App\Http\Controllers\Api\Director;

use App\Enums\CenterIncomeStatus;
use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CenterIncomeController extends Controller
{
    public function __construct(private readonly OrganizationAccessService $access) {}

    public function index(Request $request, Center $center): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->assertCenter($user, (int) $center->id);

        $rows = CenterIncome::query()
            ->where('center_id', $center->id)
            ->whereNot('status', CenterIncomeStatus::Cancelled)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('income_date')
            ->limit(200)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function store(Request $request, Center $center): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->assertCenter($user, (int) $center->id);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'income_date' => ['required', 'date'],
            'category' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'documents' => ['nullable', 'array'],
            'status' => ['nullable', 'in:draft,verified'],
        ]);

        $income = CenterIncome::query()->create([
            'center_id' => $center->id,
            'amount' => $data['amount'],
            'income_date' => $data['income_date'],
            'category' => $data['category'],
            'reference' => $data['reference'] ?? null,
            'description' => $data['description'] ?? null,
            'documents' => $data['documents'] ?? null,
            'status' => $data['status'] ?? CenterIncomeStatus::Verified->value,
            'created_by_user_id' => $user->id,
        ]);

        return response()->json(['success' => true, 'data' => $income], 201);
    }

    public function cancel(Request $request, Center $center, CenterIncome $income): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless((int) $income->center_id === (int) $center->id, 404);
        $this->assertCenter($user, (int) $center->id);

        $income->update(['status' => CenterIncomeStatus::Cancelled]);

        return response()->json(['success' => true, 'data' => $income->fresh()]);
    }

    private function assertCenter(User $user, int $centerId): void
    {
        abort_unless($this->access->centerQuery($user)->whereKey($centerId)->exists(), 403);
    }
}