<?php

namespace App\Filament\Pages;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssignedTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Assigned Tasks';

    protected static ?string $title = 'Assigned Tasks';

    protected static ?string $slug = 'assigned-tasks';

    protected string $view = 'filament.pages.task-list';

    public string $filter = 'all';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canAssign($user);
    }

    public function setFilter(string $filter): void
    {
        if (in_array($filter, ['all', 'pending', 'completed', 'overdue'], true)) {
            $this->filter = $filter;
        }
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

        return app(TaskService::class)
            ->assignedTasks($user, $this->filter)
            ->map(function (Task $task) use ($user): array {
                $row = $task->toApiArray($user);
                $row['can_complete'] = false;

                return $row;
            })
            ->all();
    }

    public function listMode(): string
    {
        return 'assigned';
    }
}
