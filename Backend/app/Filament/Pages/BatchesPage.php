<?php

namespace App\Filament\Pages;

use App\Enums\CenterStaffRole;
use App\Filament\Concerns\HighlightsAdminNavigation;
use App\Models\Employee;
use App\Models\User;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class BatchesPage extends Page
{
    use HighlightsAdminNavigation;

    /**
     * @return list<string>
     */
    public static function adminNavigationActivePaths(): array
    {
        return [
            'admin/student-batches/batches',
            'admin/student-batches/batch-detail',
            'admin/student-batches/attendance',
        ];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Batches';

    protected static ?string $title = 'Batches';

    protected static ?string $slug = 'student-batches/batches';

    protected string $view = 'filament.pages.student-batches-batches';

    public ?int $center_id = null;

    public string $name = '';

    public string $trade_name = '';

    public string $qp_code = '';

    public string $batch_number = '';

    public ?int $approved_capacity = null;

    public ?string $start_date = null;

    public ?string $scheduled_completion_date = null;

    public ?int $training_hours = null;

    public bool $has_ojt = true;

    public ?string $ojt_start_date = null;

    public ?string $ojt_end_date = null;

    public ?string $assessment_scheduled_on = null;

    public ?string $placement_due_on = null;

    public ?string $post_placement_due_on = null;

    public string $residential_mix = 'non_residential';

    public string $scheme_version = '';

    public ?int $trainer_id = null;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function createBatch(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->createBatch($user, [
                'center_id' => $this->center_id,
                'name' => $this->name,
                'trade_name' => $this->trade_name,
                'qp_code' => $this->qp_code ?: null,
                'batch_number' => $this->batch_number ?: null,
                'approved_capacity' => $this->approved_capacity,
                'start_date' => $this->start_date,
                'scheduled_completion_date' => $this->scheduled_completion_date,
                'training_hours' => $this->training_hours,
                'has_ojt' => $this->has_ojt,
                'ojt_start_date' => $this->ojt_start_date,
                'ojt_end_date' => $this->ojt_end_date,
                'assessment_scheduled_on' => $this->assessment_scheduled_on,
                'placement_due_on' => $this->placement_due_on,
                'post_placement_due_on' => $this->post_placement_due_on,
                'residential_mix' => $this->residential_mix,
                'scheme_version' => $this->scheme_version ?: null,
                'trainer_ids' => $this->trainer_id ? [$this->trainer_id] : [],
            ]);
            $this->reset(['name', 'trade_name', 'qp_code', 'batch_number', 'approved_capacity', 'training_hours', 'scheme_version']);
            $this->message = 'Batch created.';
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
        $access = app(StudentBatchAccessService::class);
        $centerIds = $access->centerQuery($user)->pluck('id');

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'batches' => $service->batches($user),
            'centres' => $access->centerQuery($user)->orderBy('name')->get(['id', 'name']),
            'trainers' => Employee::query()->whereIn('center_id', $centerIds)->where('staff_role', CenterStaffRole::Trainer->value)->orderBy('full_name')->get(['id', 'full_name', 'center_id']),
            'can_manage' => $access->canManage($user) || $user->isDirector() || $user->isProjectHead() || $user->isCenterCoordinator(),
        ];
    }
}
