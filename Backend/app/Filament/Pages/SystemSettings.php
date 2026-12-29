<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class SystemSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'System Settings';

    protected static ?string $title = 'System Settings';

    protected static ?string $slug = 'system-settings';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        return AppUpdateSettings::canAccess()
            || DeviceManagement::canAccess()
            || HolidayMaster::canAccess()
            || AccountDeletionRequests::canAccess();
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
                    'admin/system-settings',
                    'admin/app-update-settings',
                    'admin/device-management',
                    'admin/holiday-master',
                    'admin/account-deletion-requests',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(AppUpdateSettings::canAccess() ? AppUpdateSettings::getUrl() : DeviceManagement::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
