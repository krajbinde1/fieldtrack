<?php

namespace App\Filament\Pages;

use App\Models\TaskStep;
use App\Models\User;
use App\Services\Tasks\TaskService;
use App\Services\Tasks\TaskStepService;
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

    public string $newStepTitle = '';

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

    public function addStep(): void
    {
        [$user, $task] = $this->visibleTask();
        app(TaskStepService::class)->add($user, $task, ['title' => $this->newStepTitle]);
        $this->newStepTitle = '';
    }

    public function setStepStatus(int $stepId, string $status): void
    {
        [$user, $task] = $this->visibleTask();
        $step = TaskStep::query()->findOrFail($stepId);
        app(TaskStepService::class)->update($user, $task, $step, ['status' => $status]);
    }

    public function renameStep(int $stepId, string $title): void
    {
        [$user, $task] = $this->visibleTask();
        $step = TaskStep::query()->findOrFail($stepId);
        app(TaskStepService::class)->update($user, $task, $step, ['title' => $title]);
    }

    public function deleteStep(int $stepId): void
    {
        [$user, $task] = $this->visibleTask();
        $step = TaskStep::query()->findOrFail($stepId);
        app(TaskStepService::class)->delete($user, $task, $step);
    }

    public function moveStep(int $stepId, int $direction): void
    {
        [$user, $task] = $this->visibleTask();
        $ids = $task->steps()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $index = array_search($stepId, $ids, true);
        if ($index === false) {
            return;
        }
        $target = $index + $direction;
        if ($target < 0 || $target >= count($ids)) {
            return;
        }
        [$ids[$index], $ids[$target]] = [$ids[$target], $ids[$index]];
        app(TaskStepService::class)->reorder($user, $task, $ids);
    }

    /**
     * @return array{0: User, 1: \App\Models\Task}
     */
    private function visibleTask(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->taskId !== null, 403);

        return [$user, app(TaskService::class)->findVisible($user, $this->taskId)];
    }
}
