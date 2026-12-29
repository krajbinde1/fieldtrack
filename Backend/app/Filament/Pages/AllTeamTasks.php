<?php

namespace App\Filament\Pages;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskAccessService;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AllTeamTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'All Team Tasks';

    protected static ?string $title = 'All Team Tasks';

    protected static ?string $slug = 'all-team-tasks';

    protected string $view = 'filament.pages.all-team-tasks';

    public string $assignment = 'all';

    public string $status = 'all';

    public ?int $projectId = null;

    public ?int $centerId = null;

    public ?int $assignedById = null;

    public ?int $assigneeId = null;

    public string $role = '';

    public string $priority = '';

    public string $from = '';

    public string $to = '';

    public string $search = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskAccessService::class)->canViewShared($user) && $user->roleEnum()->canAccessWeb();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        $status = (string) request()->query('status', 'all');
        if (in_array($status, ['all', 'pending', 'completed', 'overdue'], true)) {
            $this->status = $status;
        }
        $assignment = (string) request()->query('assignment', 'all');
        if (in_array($assignment, ['all', 'assigned_by_me', 'assigned_to_me'], true)) {
            $this->assignment = $assignment;
        }
        $centerId = request()->integer('center_id');
        $this->centerId = $centerId > 0 ? $centerId : null;
        $assigneeId = request()->integer('assignee_user_id');
        $this->assigneeId = $assigneeId > 0 ? $assigneeId : null;
    }

    public function resetFilters(): void
    {
        $this->reset(['assignment', 'status', 'projectId', 'centerId', 'assignedById', 'assigneeId', 'role', 'priority', 'from', 'to', 'search']);
        $this->assignment = 'all';
        $this->status = 'all';
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            'assignment' => $this->assignment,
            'status' => $this->status,
            'center_id' => $this->centerId,
            'assigned_by_user_id' => $this->assignedById,
            'assignee_user_id' => $this->assigneeId,
            'role' => $this->role !== '' ? $this->role : null,
            'priority' => $this->priority !== '' ? $this->priority : null,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
            'search' => $this->search !== '' ? $this->search : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $rows = app(TaskService::class)
            ->teamTasks($user, $this->filters())
            ->map(fn (Task $task): array => $task->toApiArray($user));

        if ($this->projectId) {
            $centerIds = app(TaskService::class)->centersFor($user)
                ->where('scheme_id', $this->projectId)
                ->pluck('id')
                ->all();
            $rows = $rows->filter(fn (array $task): bool => in_array((int) ($task['center_id'] ?? 0), $centerIds, true));
        }

        return $rows->values()->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function centerOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(TaskService::class)->centersFor($user)
            ->when($this->projectId, fn ($centers) => $centers->where('scheme_id', $this->projectId))
            ->map(fn ($center): array => ['id' => (int) $center->id, 'name' => (string) $center->name])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function projectOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return \App\Models\Scheme::query()
            ->whereIn('id', app(TaskService::class)->centersFor($user)->pluck('scheme_id')->filter()->unique())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($project): array => ['id' => (int) $project->id, 'name' => (string) $project->name])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string, designation: string}>
     */
    public function peopleOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(TaskService::class)->filterPeople($user)
            ->map(fn (User $person): array => [
                'id' => (int) $person->id,
                'name' => (string) $person->name,
                'designation' => app(TaskAccessService::class)->designation($person),
            ])
            ->all();
    }
}
