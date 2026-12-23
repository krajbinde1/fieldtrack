<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TaskDetails extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Task Details';

    protected static ?string $slug = 'task-details';

    protected string $view = 'filament.pages.task-details';

    public ?int $taskId = null;

    public string $remarks = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canViewOwn($user) && $user->roleEnum()->canAccessWeb();
    }

    public function mount(): void
    {
        $taskId = request()->integer('task');
        $this->taskId = $taskId > 0 ? $taskId : null;
        abort_unless($this->taskId !== null, 404);
        $this->task();
    }

    /**
     * @return array<string, mixed>
     */
    public function task(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->taskId !== null, 403);

        return app(TaskService::class)->findVisible($user, $this->taskId)->toApiArray($user, true);
    }

    public function complete(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->taskId !== null, 403);
        $task = app(TaskService::class)->findVisible($user, $this->taskId);
        app(TaskService::class)->complete($user, $task, $this->remarks);
        $this->remarks = '';
        Notification::make()->title('Task completed')->success()->send();
    }
}
