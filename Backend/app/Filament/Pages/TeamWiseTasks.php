<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TeamWiseTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Team-wise Tasks';

    protected static ?string $title = 'Team-wise Tasks';

    protected static ?string $slug = 'team-wise-tasks';

    protected string $view = 'filament.pages.team-wise-tasks';

    public ?int $personId = null;

    public ?int $centerId = null;

    public ?int $assigneeId = null;

    public string $role = '';

    public string $status = 'all';

    public string $priority = '';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canMonitor($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        $personId = request()->integer('user_id');
        $this->personId = $personId > 0 ? $personId : null;
    }

    public function openPerson(int $personId): void
    {
        $this->personId = $personId;
    }

    public function clearPerson(): void
    {
        $this->personId = null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function summaries(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(TaskService::class)->teamSummaries($user, $this->filters());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(): ?array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->personId === null) {
            return null;
        }

        return app(TaskService::class)->personDetail($user, $this->personId, $this->filters());
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            'center_id' => $this->centerId,
            'assignee_user_id' => $this->assigneeId,
            'role' => $this->role !== '' ? $this->role : null,
            'status' => $this->status,
            'priority' => $this->priority !== '' ? $this->priority : null,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
        ];
    }

    public function resetFilters(): void
    {
        $this->reset(['centerId', 'assigneeId', 'role', 'status', 'priority', 'from', 'to']);
        $this->status = 'all';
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
            ->map(fn ($center): array => ['id' => (int) $center->id, 'name' => (string) $center->name])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function peopleOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(TaskService::class)->filterPeople($user)
            ->map(fn (User $person): array => ['id' => (int) $person->id, 'name' => (string) $person->name])
            ->all();
    }
}
