<?php

namespace App\Filament\Pages;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class MyTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'My Tasks';

    protected static ?string $title = 'My Tasks';

    protected static ?string $slug = 'my-tasks';

    protected string $view = 'filament.pages.task-list';

    public string $filter = 'all';

    public string $remarks = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canViewOwn($user) && $user->roleEnum()->canAccessWeb();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function setFilter(string $filter): void
    {
        if (in_array($filter, ['all', 'pending', 'completed', 'overdue'], true)) {
            $this->filter = $filter;
        }
    }

    public function complete(int $taskId, string $remarks = ''): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $task = Task::query()->with('steps')->findOrFail($taskId);
        app(TaskService::class)->complete($user, $task, $remarks !== '' ? $remarks : $this->remarks);
        $this->remarks = '';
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
            ->myTasks($user, $this->filter)
            ->map(fn (Task $task): array => $task->toApiArray($user))
            ->all();
    }

    public function listMode(): string
    {
        return 'mine';
    }
}
