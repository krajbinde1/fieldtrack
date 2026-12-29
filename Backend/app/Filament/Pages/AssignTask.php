<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskAccessService;
use App\Services\Tasks\TaskService;
use App\Support\AttendanceCalendar;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class AssignTask extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlusCircle;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Assign Task';

    protected static ?string $title = 'Assign Task';

    protected static ?string $slug = 'assign-task';

    protected string $view = 'filament.pages.assign-task';

    public ?int $centerId = null;

    public string $assigneeRole = '';

    public ?int $assigneeId = null;

    public string $titleText = '';

    public string $description = '';

    public string $dueDate = '';

    public string $priority = 'normal';

    public string $assigneeSearch = '';

    public bool $saving = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canAssign($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        $centers = $this->centerOptions();
        if (count($centers) === 1) {
            $this->centerId = $centers[0]['id'];
        }
    }

    public function updatedCenterId(): void
    {
        $this->assigneeRole = '';
        $this->assigneeId = null;
    }

    public function updatedAssigneeRole(): void
    {
        $this->assigneeId = null;
    }

    public function save(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        if ($this->saving) {
            return;
        }
        $this->saving = true;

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
            $this->saving = false;
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first() ?: 'Could not assign the task.')
                ->danger()
                ->send();

            throw $exception;
        }

        $this->reset(['assigneeId', 'titleText', 'description', 'dueDate']);
        $this->priority = 'normal';
        $this->saving = false;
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
     * @return list<array{value: string, label: string}>
     */
    public function roleOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->centerId === null) {
            return [];
        }

        return app(TaskService::class)->rolesFor($user, $this->centerId);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function assigneeOptions(): array
    {
        $user = auth()->user();
        if (! $user instanceof User || $this->centerId === null) {
            return [];
        }

        $search = mb_strtolower(trim($this->assigneeSearch));

        return app(TaskService::class)
            ->assigneesFor($user, $this->centerId, $this->assigneeRole !== '' ? $this->assigneeRole : null)
            ->map(fn (User $assignee): array => app(TaskAccessService::class)->personCard($assignee))
            ->filter(function (array $person) use ($search): bool {
                if ($search === '') {
                    return true;
                }

                return str_contains(mb_strtolower((string) $person['name']), $search)
                    || str_contains(mb_strtolower((string) $person['designation']), $search);
            })
            ->values()
            ->all();
    }

    public function assignedByName(): string
    {
        $user = auth()->user();

        return $user instanceof User ? (string) $user->name : '';
    }

    public function assignedByDesignation(): string
    {
        $user = auth()->user();

        return $user instanceof User ? app(TaskAccessService::class)->designation($user) : '';
    }

    public function assignedDateLabel(): string
    {
        return AttendanceCalendar::now()->format('d M Y, h:i A');
    }
}
