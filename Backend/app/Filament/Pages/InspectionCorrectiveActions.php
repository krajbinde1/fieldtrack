<?php

namespace App\Filament\Pages;

use App\Models\InspectionCorrectiveAction;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class InspectionCorrectiveActions extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Corrective Actions';

    protected static ?string $title = 'Corrective Actions';

    protected static ?string $slug = 'centre-inspection/corrective-actions';

    protected string $view = 'filament.pages.inspection-corrective-actions';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(InspectionAccessService::class)->canViewModule($user)
            && ! $user->isEmployeeUser()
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

        return InspectionCorrectiveAction::query()->with(['inspection', 'assignee'])->whereIn('center_id', $ids)->latest('id')->limit(100)->get();
    }
}
