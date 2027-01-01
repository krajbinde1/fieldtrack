<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Expenses\ExpensePaymentReconciliation as ReconciliationService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ExpensePaymentReconciliation extends Page
{
    protected static ?string $slug = 'expense-payment-reconciliation';

    protected static ?string $title = 'Expense Payment Reconciliation';

    protected static ?string $navigationLabel = 'Payment Reconciliation';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected string $view = 'filament.pages.expense-payment-reconciliation';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isFinanceTeam() || $user->isAdmin() || $user->isDirector());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Finance Management';
    }

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        $user = auth()->user();

        return app(ReconciliationService::class)->report($user instanceof User ? $user : null);
    }
}
