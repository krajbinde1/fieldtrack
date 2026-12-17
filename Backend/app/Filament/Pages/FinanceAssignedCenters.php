<?php

namespace App\Filament\Pages;

use App\Models\Center;
use App\Models\User;
use App\Services\OrganizationAccessService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class FinanceAssignedCenters extends Page
{
    protected static ?string $slug = 'assigned-centers';

    protected static ?string $title = 'Assigned Centers';

    protected static ?string $navigationLabel = 'Assigned Centers';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected string $view = 'filament.pages.finance-assigned-centers';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isFinanceTeam();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /**
     * @return Collection<int, Center>
     */
    public function centers(): Collection
    {
        $user = auth()->user();
        $ids = $user instanceof User
            ? app(OrganizationAccessService::class)->visibleCenterIds($user)
            : [];
        $query = Center::query()->with('scheme')->orderBy('name');
        if (is_array($ids)) {
            $query->whereIn('id', $ids === [] ? [-1] : $ids);
        }

        return $query->get();
    }
}
