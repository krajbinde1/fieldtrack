<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\AdminDashboardService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CctvMonitoring extends Page
{
    protected static ?string $slug = 'cctv-monitoring';

    protected static ?string $title = 'Live CCTV Monitoring';

    protected static ?string $navigationLabel = 'CCTV Monitoring';

    protected static string|\UnitEnum|null $navigationGroup = 'Monitoring';

    protected static ?int $navigationSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected string $view = 'filament.pages.cctv-monitoring';

    public string $projectId = '';

    public string $centerId = '';

    public int $grid = 4;

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedProjectId(): void
    {
        $this->centerId = '';
    }

    public function setGrid(int $grid): void
    {
        if (in_array($grid, [4, 9, 16], true)) {
            $this->grid = $grid;
        }
    }

    /**
     * @return array{projects: list<array{id: int, name: string}>, centers: list<array{id: int, name: string, scheme_id: int}>}
     */
    public function options(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        $options = app(AdminDashboardService::class)->filterOptions(
            $user,
            $this->projectId !== '' ? (int) $this->projectId : null,
        );

        return [
            'projects' => $options['projects'],
            'centers' => $options['centers'],
        ];
    }
}
