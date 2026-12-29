<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\CenterBudgetOverviewWidget;
use App\Filament\Widgets\CenterFinancialOverviewWidget;
use App\Models\User;
use App\Services\AdminCenterContext;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

class CenterDashboard extends Dashboard
{
    protected static string $routePath = '/center-dashboard';

    protected static ?int $navigationSort = -1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function getNavigationLabel(): string
    {
        return 'Center Dashboard';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AdminCenterContext::class)->participatesInCenterSelection($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->visible(
                fn (): bool => app(AdminCenterContext::class)->showsCenterModuleNavigation(),
            ),
            parent::getNavigationItems(),
        );
    }

    public function mount(): void
    {
        $user = auth()->user();

        if ($user instanceof User
            && app(AdminCenterContext::class)->participatesInCenterSelection($user)
            && ! app(AdminCenterContext::class)->hasValidSelection($user)) {
            $this->redirect('/admin/centers');
        }
    }

    public function getTitle(): string
    {
        $user = auth()->user();
        $center = $user instanceof User
            ? app(AdminCenterContext::class)->centerFor($user)
            : null;

        return $center ? $center->name.' Dashboard' : 'Center Dashboard';
    }

    protected function showsOrganizationWideDashboard(): bool
    {
        return false;
    }

    /**
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        $widgets = parent::getWidgets();
        $user = auth()->user();
        if ($user instanceof User && CenterFinancialOverviewWidget::canView()) {
            array_unshift($widgets, CenterFinancialOverviewWidget::class);
        }
        if ($user instanceof User && CenterBudgetOverviewWidget::canView()) {
            $widgets = array_values(array_filter(
                $widgets,
                fn ($widget): bool => $widget !== CenterBudgetOverviewWidget::class,
            ));
            array_unshift($widgets, CenterBudgetOverviewWidget::class);
        }

        return $widgets;
    }
}
