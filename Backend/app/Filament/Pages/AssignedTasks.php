<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssignedTasks extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'assigned-tasks';

    protected string $view = 'filament.pages.task-list';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canAssign($user);
    }

    public function mount(): void
    {
        $this->redirect(AllTeamTasks::getUrl(['assignment' => 'assigned_by_me']));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        return [];
    }

    public function listMode(): string
    {
        return 'assigned';
    }

    public string $filter = 'all';
}
