<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\FinancialReports;
use App\Models\User;
use App\Services\Finance\CenterFinancialReportService;
use Filament\Widgets\Widget;

class FinancialReportsNavWidget extends Widget
{
    protected string $view = 'filament.widgets.financial-reports-nav-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CenterFinancialReportService::class)->canView($user);
    }

    public function url(): string
    {
        return FinancialReports::getUrl();
    }
}
