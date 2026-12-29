<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use BackedEnum;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class FinancialReports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance & Expenses';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Financial Reports';

    protected static ?string $title = 'Financial Reports';

    protected static ?string $slug = 'financial-reports';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        return ExpenseFinancialReports::canAccess() || FinancePaymentReports::canAccess();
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
                    'admin/financial-reports',
                    'admin/expense-financial-reports',
                    'admin/payment-reports',
                    'admin/center-incomes',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(ExpenseFinancialReports::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
