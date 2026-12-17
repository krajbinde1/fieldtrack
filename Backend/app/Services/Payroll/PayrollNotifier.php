<?php

namespace App\Services\Payroll;

use App\Models\AppNotification;
use App\Models\User;

final class PayrollNotifier
{
    public function send(User $user, string $type, string $title, string $body, string $mobileRoute, string $webRoute, string $dedupe): void
    {
        AppNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => [
                    'route' => $mobileRoute,
                    'web_route' => $webRoute,
                ],
            ],
        );
    }

    /**
     * @param  iterable<User>  $users
     */
    public function sendMany(iterable $users, string $type, string $title, string $body, string $mobileRoute, string $webRoute, string $dedupePrefix): void
    {
        foreach ($users as $user) {
            if (! $user->is_active) {
                continue;
            }

            $this->send($user, $type, $title, $body, $mobileRoute, $webRoute, $dedupePrefix.':'.$user->id);
        }
    }
}
