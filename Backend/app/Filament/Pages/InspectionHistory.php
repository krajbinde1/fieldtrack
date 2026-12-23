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

        return $user instanceof User && app(InspectionAccessService::class)->canViewReports($user);
    }

    public function records()
    {
        $user = auth()->user();
        $ids = app(InspectionAccessService::class)->centerQuery($user)->pluck('id');

        return Inspection::query()->with(['center', 'inspector'])->whereIn('center_id', $ids)->latest('id')->limit(100)->get();
    }
}
