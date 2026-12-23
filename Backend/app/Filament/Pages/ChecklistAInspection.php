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

    protected static ?string $navigationLabel = 'Centre Inspection';

    protected static ?string $title = 'Centre Inspection';

    protected static ?string $slug = 'centre-inspection/checklist-a';

    protected string $view = 'filament.pages.checklist-a-inspection';

    public static function canAccess(): bool
    {
        return false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    protected static bool $isDiscovered = false;
}
