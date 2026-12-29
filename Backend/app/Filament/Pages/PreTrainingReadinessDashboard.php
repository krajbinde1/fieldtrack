<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class PreTrainingReadinessDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Pre-Training Readiness';

    protected static ?string $title = 'Pre-Training Readiness';

    protected static ?string $slug = 'centre-inspection/pre-training';

    protected string $view = 'filament.pages.centre-inspection-dashboard';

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

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        return app(InspectionService::class)->dashboard($user, [
            'inspection_type' => request()->query('inspection_type', 'training_centre_dd'),
        ]);
    }

    public function startInspection(int $centerId): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        abort_unless(app(InspectionAccessService::class)->canInspect($user), 403);
        $this->redirect('/admin/centre-inspection/start/'.$centerId.'?inspection_type='.request()->query('inspection_type', 'training_centre_dd'));
    }
}
