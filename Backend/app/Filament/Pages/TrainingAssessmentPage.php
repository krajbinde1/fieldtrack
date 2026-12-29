<?php

namespace App\Filament\Pages;

use App\Filament\Support\AdminModuleTabs;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use BackedEnum;

class TrainingAssessmentPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Training & Assessment';

    protected static ?string $title = 'Training & Assessment';

    protected static ?string $slug = 'student-batches/training-assessment';

    protected string $view = 'filament.pages.admin-hub';

    public static function canAccess(): bool
    {
        return StudentOjtPage::canAccess() || StudentAssessmentPage::canAccess();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->isAdmin() === true && static::canAccess();
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->sort(static::getNavigationSort())
                ->isActiveWhen(fn (): bool => AdminModuleTabs::requestMatches([
                    'admin/student-batches/training-assessment',
                    'admin/student-batches/ojt',
                    'admin/student-batches/assessment',
                ]))
                ->url(static::getNavigationUrl()),
        ];
    }

    public function mount(): void
    {
        $this->redirect(StudentOjtPage::getUrl());
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return [];
    }
}
