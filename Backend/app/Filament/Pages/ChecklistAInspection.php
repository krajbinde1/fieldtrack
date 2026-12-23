<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Inspection\InspectionAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ChecklistAInspection extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = 'Centre Inspection';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Checklist A – Internal Quality Inspection';

    protected static ?string $title = 'Checklist A – Internal Quality Inspection';

    protected static ?string $slug = 'centre-inspection/checklist-a';

    protected string $view = 'filament.pages.checklist-a-inspection';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(InspectionAccessService::class)->canViewReports($user);
    }
}
