<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class AssignTask extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Assign Task';

    protected static ?string $title = 'Assign Task';

    protected static ?string $slug = 'assign-task';

    protected string $view = 'filament.pages.assign-task';

    public ?int $centerId = null;

    public ?int $assigneeId = null;

    public string $titleText = '';

    public string $description = '';

    public string $dueDate = '';

    public string $priority = 'normal';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canAssign($user);
    }

    public function updatedCenterId(): void
    {
        $this->assigneeId = null;
    }

    public function save(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        try {
            app(TaskService::class)->assign($user, [
                'center_id' => $this->centerId,
                'assignee_user_id' => $this->assigneeId,
                'title' => $this->titleText,
                'description' => $this->description,
                'due_date' => $this->dueDate,
                'priority' => $this->priority,
            ]);
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first() ?: 'Could not assign the task.')
                ->danger()
                ->send();

            throw $exception;
        }

        $this->reset(['centerId', 'assigneeId', 'titleText', 'description', 'dueDate']);
        $this->priority = 'normal';
        Notification::make()->title('Task assigned')->success()->send();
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
    public function assigneeOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->centerId === null) {
            return [];
        }

        return app(TaskService::class)->assigneesFor($user, $this->centerId)
            ->map(fn (User $assignee): array => ['id' => (int) $assignee->id, 'name' => (string) $assignee->name])
            ->all();
    }

    public function assigneeLabel(): string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isCenterManager() ? 'Employee' : 'Center Manager';
    }
}
