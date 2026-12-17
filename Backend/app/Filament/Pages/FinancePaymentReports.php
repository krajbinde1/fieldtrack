<?php

namespace App\Filament\Pages;

use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class FinancePaymentReports extends Page
{
    protected static ?string $slug = 'payment-reports';

    protected static ?string $title = 'Payment Reports';

    protected static ?string $navigationLabel = 'Payment Reports';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected string $view = 'filament.pages.finance-payment-reports';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isFinanceTeam() || $user->isAdmin() || $user->isDirector());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        $user = auth()->user();

        return $user instanceof User && $user->isFinanceTeam() ? null : 'Expenses';
    }

    /**
     * @return array{
     *     warning: bool,
     *     centers: list<array{center: string, payments: int, amount: string}>,
     *     pending: Collection<int, ExpenseClaim>,
     *     payments: Collection<int, ExpensePayment>
     * }
     */
    public function report(): array
    {
        $user = auth()->user();
        $service = app(ExpenseClaimService::class);
        if (! $user instanceof User) {
            return [
                'warning' => false,
                'centers' => [],
                'pending' => collect(),
                'payments' => collect(),
            ];
        }

        return [
            'warning' => $service->missingFinanceAssignment($user),
            'centers' => $service->centerPaymentSummary($user),
            'pending' => $service->pendingPaymentQuery($user)->with(['center', 'employee', 'createdBy'])->latest('id')->limit(25)->get(),
            'payments' => $service->recentPayments($user, 50),
        ];
    }
}
