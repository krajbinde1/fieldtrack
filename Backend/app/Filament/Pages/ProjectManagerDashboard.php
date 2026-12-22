<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CenterFinancialOverviewWidget;
use App\Models\User;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class ProjectManagerDashboard extends CenterDashboard
{
    protected static string $routePath = '/project-manager-dashboard';

    protected static ?int $navigationSort = -1;

    public static function getNavigationLabel(): string
    {
        return 'Project Manager Dashboard';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isProjectHead();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function getTitle(): string
    {
        return 'Project Manager Dashboard';
    }

    /**
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            CenterFinancialOverviewWidget::class,
        ];
    }
}