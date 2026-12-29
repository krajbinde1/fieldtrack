<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HighlightsAdminNavigation;
use App\Models\Inspection;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class InspectionReports extends Page
{
    use HighlightsAdminNavigation;

    /**
     * @return list<string>
     */
    public static function adminNavigationActivePaths(): array
    {
        return [
            'admin/centre-inspection/reports',
            'admin/centre-inspection/scorecards',
            'admin/centre-inspection/corrective-actions',
        ];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Inspection Reports';

    protected static ?string $title = 'Inspection Reports';

    protected static ?string $slug = 'centre-inspection/reports';

    protected string $view = 'filament.pages.inspection-reports';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(InspectionAccessService::class)->canViewReports($user)
            && app(InspectionAccessService::class)->hasEligibleCenters($user);
    }

    public function records()
    {
        $user = auth()->user();
        $ids = app(InspectionAccessService::class)->eligibleCenterQuery($user)->pluck('id');

        return Inspection::query()->with(['center', 'scores', 'correctiveActions'])->whereIn('center_id', $ids)->where('status', 'submitted')->latest('submitted_at')->limit(100)->get();
    }
}
