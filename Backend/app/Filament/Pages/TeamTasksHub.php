<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TeamTasksHub extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Team Tasks';

    protected static ?string $title = 'Team Tasks';

    protected static ?string $slug = 'team-tasks';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        return AllTeamTasks::canAccess() || CenterWiseTasks::canAccess() || TeamWiseTasks::canAccess();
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
                    'admin/team-tasks',
                    'admin/all-team-tasks',
                    'admin/center-wise-tasks',
                    'admin/team-wise-tasks',
                ]) && ! (trim(request()->path(), '/') === 'admin/all-team-tasks' && request()->query('assignment') === 'assigned_by_me'))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(AllTeamTasks::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
