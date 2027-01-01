<?php

namespace App\Services\Notifications;

use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use Throwable;

/**
 * In-app and push alerts for leave, admissions, and admission targets.
 * A notification failure does not change the workflow that already succeeded.
 */
final class CenterAlertNotifier
{
    public function __construct(
        private readonly WalletNotifier $notifier = new WalletNotifier,
    ) {}

    public function managers(Center $center, string $type, string $dedupe, string $title, string $body, string $route): void
    {
        $this->safely(function () use ($center, $type, $dedupe, $title, $body, $route): void {
            $users = $center->centerManagers()
                ->where('users.is_active', true)
                ->where('users.role', \App\Enums\UserRole::CenterManager->value)
                ->where(function ($query): void {
                    $query->where('users.is_center_login', false)
                        ->orWhereNull('users.is_center_login');
                })
                ->get();
            $this->notifier->notifyUsers($users, $type, $dedupe, $title, $body, $route);
        });
    }

    public function employee(Employee $employee, string $type, string $dedupe, string $title, string $body, string $route): void
    {
        $this->safely(function () use ($employee, $type, $dedupe, $title, $body, $route): void {
            $user = User::query()
                ->where('employee_id', $employee->id)
                ->where('is_active', true)
                ->first();
            if (! $user instanceof User || $user->isFinanceTeam()) {
                return;
            }

            $this->notifier->notify($user, $type, $dedupe, $title, $body, $route);
        });
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable) {
            // The business action has already been saved.
        }
    }
}
