<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class FinanceDashboard extends Page
{
    protected static ?string $slug = 'finance-dashboard';

    protected static ?string $title = 'Main Dashboard';

    protected static ?string $navigationLabel = 'Main Dashboard';

    protected static ?int $navigationSort = -2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected string $view = 'filament.pages.finance-dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isFinanceTeam();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /**
     * @return array<string, mixed>
     */
    public function stats(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $stats = app(ExpenseClaimService::class)->financeDashboard($user);
        $budget = app(\App\Services\Budget\CenterBudgetService::class)->dashboard($user);
        $summary = $budget['summary'] ?? [];
        $stats['available_budget'] = '₹'.($summary['available_budget'] ?? '0.00');
        $stats['outstanding_company_principal'] = '₹'.($summary['outstanding_company_principal'] ?? '0.00');
        $stats['interest_as_of'] = $summary['as_of'] ?? now('Asia/Kolkata')->toDateString();

        return $stats;
    }
}
