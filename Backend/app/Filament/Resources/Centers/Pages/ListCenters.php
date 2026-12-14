<?php

namespace App\Filament\Resources\Centers\Pages;

use App\Filament\Concerns\HoldsPendingCenterAccounts;
use App\Filament\Resources\Centers\CenterResource;
use App\Models\User;
use App\Services\CenterDeletionGuard;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

class ListCenters extends ListRecords
{
    use HoldsPendingCenterAccounts;

    protected static string $resource = CenterResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return 'Review and manage centers across your authorized organization scope.';
    }

    public function getTableRecords(): Collection|Paginator|CursorPaginator
    {
        $records = parent::getTableRecords();

        if (auth()->user()?->isAdmin() === true) {
            $collection = method_exists($records, 'getCollection') ? $records->getCollection() : $records;
            app(CenterDeletionGuard::class)->prime(
                $collection->map(fn (mixed $record): int => (int) (is_object($record) ? $record->getKey() : 0))->all(),
            );
        }

        return $records;
    }

    protected function makeTable(): Table
    {
        $table = parent::makeTable();

        $user = auth()->user();
        if (! $user instanceof User || ! ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager())) {
            return $table;
        }

        return $table
            ->recordUrl(null)
            ->recordAction('openDashboard');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->visible(fn (): bool => CenterResource::canCreate()),
        ];
    }
}
