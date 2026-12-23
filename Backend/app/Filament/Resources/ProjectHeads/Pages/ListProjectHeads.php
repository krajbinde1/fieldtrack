<?php

namespace App\Filament\Resources\ProjectHeads\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\ProjectHeads\ProjectHeadResource;
use App\Models\User;
use Filament\Resources\Pages\ListRecords;

class ListProjectHeads extends ListRecords
{
    protected static string $resource = ProjectHeadResource::class;

    public function mount(): void
    {
        $user = auth()->user();
        $url = $user instanceof User && $user->isCenterCoordinator()
            ? EmployeeResource::getUrl()
            : OrgUserResource::getUrl();

        $this->redirect($url);
    }
}
