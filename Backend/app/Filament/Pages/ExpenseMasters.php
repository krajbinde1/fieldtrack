<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ExpenseCategoryCatalogs\ExpenseCategoryCatalogResource;
use App\Filament\Resources\Vendors\VendorResource;
use App\Filament\Support\AdminModuleTabs;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ExpenseMasters extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance & Expenses';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Expense Masters';

    protected static ?string $title = 'Expense Masters';

    protected static ?string $slug = 'expense-masters';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        return VendorResource::canAccess() || ExpenseCategoryCatalogResource::canAccess();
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
                    'admin/expense-masters',
                    'admin/vendors',
                    'admin/expense-category-catalogs',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(VendorResource::canAccess() ? VendorResource::getUrl() : ExpenseCategoryCatalogResource::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
