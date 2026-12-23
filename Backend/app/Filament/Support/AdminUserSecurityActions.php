<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Services\Auth\AdminPasswordManagementService;
use App\Services\Auth\UserDevicePolicyService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

final class AdminUserSecurityActions
{
    public static function passwordManagement(?User $record = null): Action
    {
        return Action::make('passwordManagement')
            ->label('Password Management')
            ->icon(Heroicon::OutlinedKey)
            ->color('warning')
            ->visible(fn (): bool => auth()->user()?->isAdmin() === true)
            ->authorize(fn (): bool => auth()->user()?->isAdmin() === true)
            ->modalHeading('Password Management')
            ->modalDescription(fn (): string => app(AdminPasswordManagementService::class)->currentPasswordCannotBeRetrieved())
            ->modalSubmitActionLabel('Reset Password')
            ->form([
                Placeholder::make('hash_notice')
                    ->label('Current password')
                    ->content('The current password cannot be retrieved. Passwords are stored as a secure hash.'),
                TextInput::make('admin_password')
                    ->label('Confirm your administrator password')
                    ->password()
                    ->revealable()
                    ->required(),
                Checkbox::make('confirmed')
                    ->label('I confirm this password reset. The user must change the temporary password on the next login.')
                    ->required()
                    ->accepted(),
            ])
            ->action(function (User $record, array $data, $livewire): void {
                $actor = auth()->user();
                abort_unless($actor instanceof User && $actor->isAdmin(), 403);

                try {
                    $temporary = app(AdminPasswordManagementService::class)->reset(
                        $actor,
                        $record,
                        (string) ($data['admin_password'] ?? ''),
                        (bool) ($data['confirmed'] ?? false),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->title($exception->validator->errors()->first() ?: 'Password reset failed.')
                        ->danger()
                        ->send();

                    throw $exception;
                }

                if (method_exists($livewire, 'revealTemporaryPassword')) {
                    $livewire->revealTemporaryPassword($temporary);
                }

                Notification::make()
                    ->title('Temporary password generated. Copy it now. It will not be shown again.')
                    ->success()
                    ->send();
            });
    }

    public static function deviceRegistration(): Action
    {
        return Action::make('deviceRegistration')
            ->label(fn (User $record): string => $record->deviceRegistrationRequired() ? 'Device Registration ON' : 'Device Registration OFF')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color(fn (User $record): string => $record->deviceRegistrationRequired() ? 'success' : 'gray')
            ->visible(fn (): bool => auth()->user()?->isAdmin() === true)
            ->authorize(fn (): bool => auth()->user()?->isAdmin() === true)
            ->modalHeading('Device Registration')
            ->modalDescription(fn (User $record): string => $record->deviceRegistrationRequired()
                ? 'Turn device registration OFF for this user only? Login credentials will still be required.'
                : 'Turn device registration ON for this user? Existing registered devices will be preserved.')
            ->modalSubmitActionLabel('Confirm change')
            ->form([
                Checkbox::make('confirmed')
                    ->label('I confirm this device registration change for this user only.')
                    ->required()
                    ->accepted(),
            ])
            ->action(function (User $record, array $data): void {
                $actor = auth()->user();
                abort_unless($actor instanceof User && $actor->isAdmin(), 403);

                $next = ! $record->deviceRegistrationRequired();
                app(UserDevicePolicyService::class)->set($actor, $record, $next, (bool) ($data['confirmed'] ?? false));

                Notification::make()
                    ->title(app(UserDevicePolicyService::class)->label($next))
                    ->success()
                    ->send();
            });
    }
}
