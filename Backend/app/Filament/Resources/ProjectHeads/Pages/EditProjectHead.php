<?php

namespace App\Filament\Resources\ProjectHeads\Pages;

use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\ProjectHeads\ProjectHeadResource;
use Filament\Resources\Pages\EditRecord;

class EditProjectHead extends EditRecord
{
    protected static string $resource = ProjectHeadResource::class;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->redirect(OrgUserResource::getUrl('edit', ['record' => $this->getRecord()]));
    }
}
