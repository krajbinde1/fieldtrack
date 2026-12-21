<?php

namespace App\Filament\Resources\ExpenseCategoryCatalogs\Pages;

use App\Filament\Resources\ExpenseCategoryCatalogs\ExpenseCategoryCatalogResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ListExpenseCategoryCatalogs extends ManageRecords
{
    protected static string $resource = ExpenseCategoryCatalogResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}