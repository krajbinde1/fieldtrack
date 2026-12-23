<?php

namespace App\Filament\Pages;

use App\Models\InspectionBatch;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\Inspection\InspectionCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class BatchDetailPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Batch Detail';

    protected static ?string $slug = 'student-batches/batch-detail';

    protected string $view = 'filament.pages.student-batches-batch-detail';

    public ?InspectionBatch $batch = null;

    /** @var list<int|string> */
    public array $admission_ids = [];

    public string $stage = '';

    public string $reason = '';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function mount(): void
    {
        $this->batch = InspectionBatch::query()->findOrFail((int) request()->query('batch'));
        $this->stage = $this->batch->batch_stage ?: 'admission_enrollment';
    }

    public function assignStudents(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->batch instanceof InspectionBatch, 403);
        try {
            app(StudentBatchService::class)->assignStudents($user, $this->batch, $this->admission_ids);
            $this->admission_ids = [];
            $this->message = 'Students assigned to the batch.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function changeStage(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->batch instanceof InspectionBatch, 403);
        try {
            app(StudentBatchService::class)->changeBatchStage($user, $this->batch, $this->stage, $this->reason, $this->batch->has_ojt === false);
            $this->reason = '';
            $this->message = 'Batch stage updated.';
            $this->batch = $this->batch->fresh();
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        abort_unless($this->batch instanceof InspectionBatch, 404);

        return app(StudentBatchService::class)->batchDetail($user, $this->batch) + [
            'stages' => InspectionCatalog::batchStages(),
        ];
    }
}
