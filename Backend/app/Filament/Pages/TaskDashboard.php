<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Tasks\TaskService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class TaskDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Tasks';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Task Dashboard';

    protected static ?string $title = 'Task Dashboard';

    protected static ?string $slug = 'task-dashboard';

    protected string $view = 'filament.pages.task-dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canMonitor($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    /**
     * @return array{total: int, pending: int, completed: int, overdue: int}
     */
    public function counts(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return ['total' => 0, 'pending' => 0, 'completed' => 0, 'overdue' => 0];
        }

        return app(TaskService::class)->dashboardCounts($user);
    }

    public function canAssign(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(TaskService::class)->canAssign($user);
    }
}
