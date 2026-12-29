<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CenterWiseTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Center-wise Tasks';

    protected static ?string $title = 'Center-wise Tasks';

    protected static ?string $slug = 'center-wise-tasks';

    protected string $view = 'filament.pages.center-wise-tasks';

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
        $centerId = request()->integer('center_id');
        $this->centerId = $centerId > 0 ? $centerId : null;
    }

    public function openCenter(int $centerId): void
    {
        $this->centerId = $centerId;
    }

    public function clearCenter(): void
    {
        $this->centerId = null;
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

        return app(TaskService::class)->centerSummaries($user, $this->filters());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function detail(): ?array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->centerId === null) {
            return null;
        }

        return app(TaskService::class)->centerDetail($user, $this->centerId, $this->filters());
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            'status' => $this->status,
            'assignee_user_id' => $this->assigneeId,
            'role' => $this->role !== '' ? $this->role : null,
            'priority' => $this->priority !== '' ? $this->priority : null,
            'from' => $this->from !== '' ? $this->from : null,
            'to' => $this->to !== '' ? $this->to : null,
        ];
    }

    public function resetFilters(): void
    {
        $this->reset(['assigneeId', 'role', 'status', 'priority', 'from', 'to']);
        $this->status = 'all';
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
