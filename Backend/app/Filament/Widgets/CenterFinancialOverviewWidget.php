<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Finance\CenterFinancialOverviewService;
use Filament\Widgets\Widget;
use Livewire\Attributes\Url;

class CenterFinancialOverviewWidget extends Widget
{
    protected string $view = 'filament.widgets.center-financial-overview-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    #[Url(as: 'finance_period')]
    public string $period = 'financial_year';

    public ?string $from = null;

    public ?string $to = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isDirector() || $user->isCenterCoordinator() || $user->isAdmin());
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $center = app(AdminCenterContext::class)->centerFor($user);
        if ($center === null) {
            return [];
        }

        return app(CenterFinancialOverviewService::class)->overview(
            $user,
            (int) $center->id,
            $this->period,
            $this->from,
            $this->to,
        ) + [
            'center_name' => $center->name,
            'pdf_url' => route('admin.center-financial.report.pdf', [
                'center_id' => $center->id,
                'period' => $this->period,
                'from' => $this->from,
                'to' => $this->to,
            ]),
            'excel_url' => route('admin.center-financial.report.excel', [
                'center_id' => $center->id,
                'period' => $this->period,
                'from' => $this->from,
                'to' => $this->to,
            ]),
        ];
    }
}