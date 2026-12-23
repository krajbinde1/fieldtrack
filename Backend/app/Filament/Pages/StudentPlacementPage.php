<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use App\Support\StudentBatch\StudentBatchCatalog;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentPlacementPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Placement & Retention';

    protected static ?string $title = 'Placement & Retention';

    protected static ?string $slug = 'student-batches/placement';

    protected string $view = 'filament.pages.student-batches-placement';

    public ?int $inspection_batch_id = null;

    public ?int $admission_id = null;

    public string $company_name = '';

    public string $job_designation = '';

    public string $job_location = '';

    public ?string $joining_on = null;

    public ?string $monthly_salary = null;

    public string $employment_type = '';

    public string $status = 'placement_pending';

    public ?int $student_placement_id = null;

    public ?string $tracked_on = null;

    public string $employment_status = 'employed';

    public string $confirmation_source = '';

    public ?string $next_tracking_due_on = null;

    public string $remarks = '';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function mount(): void
    {
        $this->tracked_on = now()->toDateString();
    }

    public function savePlacement(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->savePlacement($user, [
                'inspection_batch_id' => $this->inspection_batch_id,
                'admission_id' => $this->admission_id,
                'company_name' => $this->company_name,
                'job_designation' => $this->job_designation ?: null,
                'job_location' => $this->job_location ?: null,
                'joining_on' => $this->joining_on,
                'monthly_salary' => $this->monthly_salary,
                'employment_type' => $this->employment_type ?: null,
                'status' => $this->status,
            ]);
            $this->message = 'Placement record saved.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function saveRetention(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->saveRetention($user, [
                'student_placement_id' => $this->student_placement_id,
                'tracked_on' => $this->tracked_on,
                'employment_status' => $this->employment_status,
                'confirmation_source' => $this->confirmation_source ?: null,
                'next_tracking_due_on' => $this->next_tracking_due_on,
                'remarks' => $this->remarks ?: null,
            ]);
            $this->message = 'Retention tracking record saved.';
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
        $records = $service->placementRecords($user);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'records' => $records['placements'] ?? [],
            'batches' => $service->batches($user),
            'students' => $service->students($user),
            'statuses' => StudentBatchCatalog::placementStatuses(),
            'can_manage' => app(StudentBatchAccessService::class)->canManage($user),
            'note' => 'Placement and retention statistics follow verified project rules. A single policy is not applied to every project.',
        ];
    }
}
