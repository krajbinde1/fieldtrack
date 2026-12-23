<?php

namespace App\Filament\Pages;

use App\Models\InspectionParameter;
use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use App\Services\Inspection\InspectionMasterService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ChecklistBInspection extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'DDU-GKY 2.0 Maharashtra Compliance';

    protected static ?string $title = 'DDU-GKY 2.0 Maharashtra Compliance';

    protected static ?string $slug = 'centre-inspection/checklist-b';

    protected string $view = 'filament.pages.checklist-b-inspection';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(InspectionAccessService::class)->canViewReports($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public function mount(): void
    {
        app(InspectionMasterService::class)->ensureSeeded();
    }

    /** @return array<string, mixed> */
    public function master(): array
    {
        $version = app(InspectionMasterService::class)->activeVersion('B');
        $parameters = InspectionParameter::query()->where('inspection_template_version_id', $version->id)->with('section')->orderBy('sort_order')->get();

        return [
            'version' => $version->version,
            'total' => $parameters->count(),
            'active' => $parameters->where('enabled', true)->count(),
            'draft' => $parameters->where('source_status', 'draft_sop_confirmation_pending')->count(),
            'parameters' => $parameters,
        ];
    }
}
