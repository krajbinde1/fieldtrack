<?php

namespace App\Filament\Pages;

use App\Models\Inspection;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class InspectionHistory extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Inspection History';

    protected static ?string $title = 'Inspection History';

    protected static ?string $slug = 'centre-inspection/history';

    protected string $view = 'filament.pages.inspection-history';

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
        $access = app(InspectionAccessService::class);
        $ids = $access->eligibleCenterQuery($user)->pluck('id');

        $query = Inspection::query()->with(['center', 'inspector', 'scores'])->whereIn('center_id', $ids)->latest('id');
        $centerId = (int) request()->query('center_id', 0);
        if ($centerId > 0) {
            $access->assertCanViewCenter($user, $centerId);
            $query = Inspection::query()->with(['center', 'inspector', 'scores'])->where('center_id', $centerId)->latest('id');
        }

        return $query->limit(100)->get();
    }
}
