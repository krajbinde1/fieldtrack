<?php

namespace App\Filament\Resources\ProjectHeads\Pages;

use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\ProjectHeads\ProjectHeadResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProjectHead extends CreateRecord
{
    protected static string $resource = ProjectHeadResource::class;

    public function mount(): void
    {
        $this->redirect(OrgUserResource::getUrl('create'));
    }
}
