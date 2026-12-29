<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CenterBudgetManagement;
use App\Models\User;
use App\Services\Expenses\IncomeAdjustmentService;
use Filament\Widgets\Widget;

class ExpenseInterestSummaryWidget extends Widget
{
    protected string $view = 'filament.widgets.expense-interest-summary-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(IncomeAdjustmentService::class)->dashboard($user) + [
            'url' => CenterBudgetManagement::getUrl(),
        ];
    }
}
