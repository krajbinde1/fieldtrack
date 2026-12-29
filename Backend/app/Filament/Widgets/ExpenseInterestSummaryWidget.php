<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\IncomeInterestAdjustment;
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
        $user = auth()->user();

        return $user instanceof User && ($user->isDirector() || $user->isAdmin() || $user->isCenterCoordinator());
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
            'url' => IncomeInterestAdjustment::getUrl(),
        ];
    }
}
