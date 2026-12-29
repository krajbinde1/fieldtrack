<?php

namespace App\Http\Controllers\Api\Director;

use App\Enums\CenterIncomeStatus;
use App\Http\Controllers\Controller;
use App\Models\Center;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\Finance\CenterIncomeAttachmentService;
use App\Services\OrganizationAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CenterIncomeController extends Controller
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly CenterIncomeAttachmentService $attachments,
    ) {}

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
            ->get()
            ->map(fn (CenterIncome $row): array => $row->toApiArray())
            ->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function store(Request $request, Center $center): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->assertCenter($user, (int) $center->id);

        if ($request->hasFile('documents') && $request->file('documents') instanceof UploadedFile) {
            $request->files->set('documents', [$request->file('documents')]);
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'income_date' => ['required', 'date'],
            'category' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:draft,verified'],
            ...CenterIncomeAttachmentService::fileRules(),
        ]);

        $income = DB::transaction(function () use ($center, $data, $user, $request): CenterIncome {
            $income = CenterIncome::query()->create([
                'center_id' => $center->id,
                'amount' => $data['amount'],
                'income_date' => $data['income_date'],
                'category' => $data['category'],
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? null,
                'documents' => null,
                'status' => $data['status'] ?? CenterIncomeStatus::Verified->value,
                'created_by_user_id' => $user->id,
            ]);

            $stored = $this->attachments->storeMany($income, $this->uploadedDocuments($request));
            if ($stored !== []) {
                $income->update(['documents' => $stored]);
            }

            return $income->refresh();
        });

        return response()->json(['success' => true, 'data' => $income->toApiArray()], 201);
    }

    public function download(Request $request, Center $center, CenterIncome $income, string $document): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $this->attachments->assertCanAccessIncome($user, $income, (int) $center->id);

        return $this->attachments->stream(
            $income,
            $document,
            $request->boolean('download'),
        );
    }

    public function cancel(Request $request, Center $center, CenterIncome $income): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless((int) $income->center_id === (int) $center->id, 404);
        $this->assertCenter($user, (int) $center->id);

        if (\App\Models\IncomeAdjustmentLine::query()->where('center_income_id', $income->id)->exists()) {
            abort(422, 'This income receipt has adjustments and cannot be cancelled.');
        }
        $income->update(['status' => CenterIncomeStatus::Cancelled]);

        return response()->json(['success' => true, 'data' => $income->fresh()->toApiArray()]);
    }

    /**
     * @return list<UploadedFile>
     */
    private function uploadedDocuments(Request $request): array
    {
        $files = $request->file('documents', []);
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter(
            $files,
            fn ($file): bool => $file instanceof UploadedFile,
        ));
    }

    private function assertCenter(User $user, int $centerId): void
    {
        abort_unless($this->access->centerQuery($user)->whereKey($centerId)->exists(), 403);
    }
}
