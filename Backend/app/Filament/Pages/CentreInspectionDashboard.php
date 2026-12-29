<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HighlightsAdminNavigation;
use App\Models\Inspection;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CentreInspectionDashboard extends Page
{
    use HighlightsAdminNavigation;

    /**
     * @return list<string>
     */
    public static function adminNavigationActivePaths(): array
    {
        return [
            'admin/centre-inspection',
            'admin/centre-inspection/pre-training',
            'admin/centre-inspection/history',
            'admin/centre-inspection/checklist-a',
            'admin/centre-inspection/checklist-b',
        ];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Regular Centre Inspection';

    protected static ?string $title = 'Regular Centre Inspection';

    public static function getNavigationLabel(): string
    {
        return auth()->user()?->isAdmin() === true ? 'Centre Inspection' : 'Regular Centre Inspection';
    }

    protected static ?string $slug = 'centre-inspection';

    protected string $view = 'filament.pages.centre-inspection-dashboard';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(InspectionAccessService::class)->canViewReports($user)
            && app(InspectionAccessService::class)->hasEligibleCenters($user);
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(InspectionService::class)->dashboard($user, [
            'inspection_type' => request()->query('inspection_type', 'regular'),
        ]) + [
            'history' => Inspection::query()
                ->with(['center', 'scores'])
                ->whereIn('center_id', app(InspectionAccessService::class)->eligibleCenterQuery($user)->pluck('id'))
                ->latest('id')
                ->limit(12)
                ->get(),
        ];
    }

    public function startInspection(int $centerId): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        abort_unless(app(InspectionAccessService::class)->canInspect($user), 403);
        $this->redirect('/admin/centre-inspection/start/'.$centerId);
    }
}
