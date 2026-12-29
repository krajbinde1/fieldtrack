<?php

namespace App\Filament\Pages;

use App\Models\InspectionScoreSnapshot;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ComplianceScorecards extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Compliance Scorecards';

    protected static ?string $title = 'Compliance Scorecards';

    protected static ?string $slug = 'centre-inspection/scorecards';

    protected string $view = 'filament.pages.compliance-scorecards';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(InspectionAccessService::class)->canViewReports($user)
            && app(InspectionAccessService::class)->hasEligibleCenters($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function records()
    {
        $user = auth()->user();
        $ids = app(InspectionAccessService::class)->eligibleCenterQuery($user)->pluck('id');

        return InspectionScoreSnapshot::query()
            ->with('inspection.center')
            ->whereHas('inspection', fn ($query) => $query->whereIn('center_id', $ids)->whereIn('status', ['submitted', 'finalized']))
            ->latest('id')
            ->limit(100)
            ->get();
    }
}
