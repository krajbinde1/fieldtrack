<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CenterBudgetManagement;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Budget\CenterBudgetAccess;
use App\Services\Budget\CenterBudgetCalculator;
use Filament\Widgets\Widget;

class CenterBudgetOverviewWidget extends Widget
{
    protected string $view = 'filament.widgets.center-budget-overview-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(CenterBudgetAccess::class)->canView($user);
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
        $center = app(AdminCenterContext::class)->centerFor($user);
        if ($center === null) {
            $ids = app(CenterBudgetAccess::class)->centerIds($user);
            if (count($ids) !== 1) {
                return ['url' => CenterBudgetManagement::getUrl()];
            }
            $centerId = $ids[0];
        } else {
            $centerId = (int) $center->id;
        }

        return app(CenterBudgetCalculator::class)->snapshot($centerId) + [
            'url' => CenterBudgetManagement::getUrl(['section' => 'dashboard']),
            'request_url' => CenterBudgetManagement::getUrl(['section' => 'dashboard']),
        ];
    }
}
