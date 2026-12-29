<?php

namespace App\Filament\Concerns;

use App\Filament\Support\AdminModuleTabs;
use Filament\Navigation\NavigationItem;

trait HighlightsAdminNavigation
{
    /**
     * @return list<string>
     */
    abstract public static function adminNavigationActivePaths(): array;

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        $activeRoutePattern = static::getNavigationItemActiveRoutePattern();

        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->isActiveWhen(fn (): bool => \Filament\Support\original_request()->routeIs($activeRoutePattern)
                    || (auth()->user()?->isAdmin() === true && AdminModuleTabs::requestMatches(static::adminNavigationActivePaths())))
                ->sort(static::getNavigationSort())
                ->badge(static::getNavigationBadge(), color: static::getNavigationBadgeColor())
                ->badgeTooltip(static::getNavigationBadgeTooltip())
                ->url(static::getNavigationUrl()),
        ];
    }
}
