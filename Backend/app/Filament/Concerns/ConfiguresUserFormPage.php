<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

trait ConfiguresUserFormPage
{
    public function getTitle(): string|Htmlable
    {
        return $this->isCreateUserForm() ? 'Create New User' : 'Edit User';
    }

    public function getHeading(): string|Htmlable
    {
        $title = $this->isCreateUserForm() ? 'Create New User' : 'Edit User';
        $icon = $this->isCreateUserForm() ? 'heroicon-o-user-plus' : 'heroicon-o-pencil-square';

        return new HtmlString(
            '<span class="sn-user-form-heading">'
            .'<span class="sn-user-form-heading-icon" aria-hidden="true">'.svg($icon, 'sn-user-form-heading-svg')->toHtml().'</span>'
            .'<span>'.e($title).'</span>'
            .'</span>'
        );
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->isCreateUserForm()
            ? 'Add a new team member to SkillNexus ERP'
            : 'Update team member information';
    }

    /**
     * @return array<string, string>
     */
    public function getBreadcrumbs(): array
    {
        $resource = static::getResource();

        return [
            $resource::getUrl('index') => 'Team Management',
            url()->current() => $this->isCreateUserForm() ? 'Create User' : 'Edit User',
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        if ($this->isCreateUserForm()) {
            $actions = [
                $this->getCancelFormAction()
                    ->label('Cancel')
                    ->color('gray')
                    ->outlined(),
            ];

            if ($this instanceof CreateRecord && $this->canCreateAnother()) {
                $actions[] = $this->getCreateAnotherFormAction()
                    ->label('Create & Add Another')
                    ->color('gray')
                    ->outlined();
            }

            $actions[] = $this->getCreateFormAction()
                ->label('Create User');

            return $actions;
        }

        return [
            $this->getCancelFormAction()
                ->label('Cancel')
                ->color('gray')
                ->outlined(),
            $this->getSaveFormAction()
                ->label('Save Changes'),
        ];
    }

    protected function isCreateUserForm(): bool
    {
        return $this instanceof CreateRecord;
    }
}
