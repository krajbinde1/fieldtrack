<?php

namespace App\Filament\Concerns;

trait RevealsTemporaryPassword
{
    public ?string $temporaryPasswordOnce = null;

    public bool $temporaryPasswordVisible = false;

    public ?int $passwordManagementUserId = null;

    public string $passwordManagementAdminPassword = '';

    public bool $passwordManagementConfirmed = false;

    public string $passwordManagementError = '';

    public function startPasswordManagement(int $userId): void
    {
        abort_unless(auth()->user()?->isAdmin() === true, 403);
        $this->passwordManagementUserId = $userId;
        $this->passwordManagementAdminPassword = '';
        $this->passwordManagementConfirmed = false;
        $this->passwordManagementError = '';
    }

    public function submitPasswordManagement(): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof \App\Models\User && $actor->isAdmin(), 403);
        $target = \App\Models\User::query()->findOrFail((int) $this->passwordManagementUserId);

        try {
            $temporary = app(\App\Services\Auth\AdminPasswordManagementService::class)->reset(
                $actor,
                $target,
                $this->passwordManagementAdminPassword,
                $this->passwordManagementConfirmed,
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->passwordManagementError = $exception->validator->errors()->first() ?: 'Password reset failed.';

            return;
        }

        $this->passwordManagementUserId = null;
        $this->passwordManagementAdminPassword = '';
        $this->passwordManagementConfirmed = false;
        $this->passwordManagementError = '';
        $this->revealTemporaryPassword($temporary);
    }

    public function cancelPasswordManagement(): void
    {
        $this->passwordManagementUserId = null;
        $this->passwordManagementAdminPassword = '';
        $this->passwordManagementConfirmed = false;
        $this->passwordManagementError = '';
    }

    public function revealTemporaryPassword(string $password): void
    {
        abort_unless(auth()->user()?->isAdmin() === true, 403);
        $this->temporaryPasswordOnce = $password;
        $this->temporaryPasswordVisible = false;
    }

    public function toggleTemporaryPasswordVisibility(): void
    {
        abort_unless(auth()->user()?->isAdmin() === true, 403);
        $this->temporaryPasswordVisible = ! $this->temporaryPasswordVisible;
    }

    public function dismissTemporaryPassword(): void
    {
        $this->temporaryPasswordOnce = null;
        $this->temporaryPasswordVisible = false;
    }
}
