<?php

namespace App\Filament\Resources\Centers\Pages;

use App\Filament\Concerns\HoldsPendingCenterAccounts;
use App\Filament\Resources\Centers\CenterResource;
use App\Models\User;
use App\Services\IssuedManagerCredentials;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditCenter extends EditRecord
{
    use HoldsPendingCenterAccounts;

    protected static string $resource = CenterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('payrollSettings')
                ->label('Payroll Settings')
                ->url(fn (): string => url('/admin/payroll?section=settings&center='.$this->getRecord()->getKey()))
                ->visible(fn (): bool => auth()->user() instanceof User && auth()->user()->isAdminOrDirector()),
        ];
    }

    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        unset($data['code'], $data['login_id'], $data['login_user_id'], $data['centerManagers'], $data['coordinators']);

        return $data;
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        try {
            parent::save($shouldRedirect, $shouldSendSavedNotification);
        } catch (\Throwable $exception) {
            app(IssuedManagerCredentials::class)->clear();

            throw $exception;
        }

        app(IssuedManagerCredentials::class)->notify();
    }
}
