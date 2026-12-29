<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\StudentBatch\StudentBatchCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentOjtPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'On-the-Job Training';

    protected static ?string $title = 'On-the-Job Training';

    protected static ?string $slug = 'student-batches/ojt';

    protected string $view = 'filament.pages.student-batches-ojt';

    public ?int $inspection_batch_id = null;

    public ?int $admission_id = null;

    public string $company_name = '';

    public string $location = '';

    public string $supervisor_name = '';

    public ?string $planned_start_on = null;

    public ?string $actual_joining_on = null;

    public ?string $planned_completion_on = null;

    public ?string $actual_completion_on = null;

    public ?int $duration_hours = null;

    public string $stipend_note = '';

    public string $status = 'not_yet_due';

    public string $remarks = '';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function saveOjt(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->saveOjt($user, [
                'inspection_batch_id' => $this->inspection_batch_id,
                'admission_id' => $this->admission_id,
                'company_name' => $this->company_name ?: null,
                'location' => $this->location ?: null,
                'supervisor_name' => $this->supervisor_name ?: null,
                'planned_start_on' => $this->planned_start_on,
                'actual_joining_on' => $this->actual_joining_on,
                'planned_completion_on' => $this->planned_completion_on,
                'actual_completion_on' => $this->actual_completion_on,
                'duration_hours' => $this->duration_hours,
                'stipend_note' => $this->stipend_note ?: null,
                'status' => $this->status,
                'remarks' => $this->remarks ?: null,
            ]);
            $this->message = 'OJT record saved.';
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

        $service = app(StudentBatchService::class);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'records' => $service->ojtRecords($user),
            'batches' => $service->batches($user),
            'students' => $service->students($user),
            'statuses' => StudentBatchCatalog::ojtStatuses(),
            'can_manage' => app(StudentBatchAccessService::class)->canManage($user),
        ];
    }
}
