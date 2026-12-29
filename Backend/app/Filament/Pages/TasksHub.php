<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TasksHub extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Tasks';

    protected static ?string $title = 'Tasks';

    protected static ?string $slug = 'tasks';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && (MyTasks::canAccess() || TaskDashboard::canAccess() || AssignTask::canAccess());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->isAdmin() === true && static::canAccess();
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->sort(static::getNavigationSort())
                ->isActiveWhen(fn (): bool => AdminModuleTabs::requestMatches([
                    'admin/tasks',
                    'admin/task-dashboard',
                    'admin/my-tasks',
                    'admin/assign-task',
                    'admin/assigned-tasks',
                    'admin/task-details',
                ]) || (trim(request()->path(), '/') === 'admin/all-team-tasks' && request()->query('assignment') === 'assigned_by_me'))
                ->url(static::getNavigationUrl()),
        ];
    }

    /** @return array<string, mixed> */
    public function mount(): void
    {
        $this->redirect(MyTasks::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
