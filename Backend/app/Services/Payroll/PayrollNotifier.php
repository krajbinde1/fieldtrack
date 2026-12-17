<?php

namespace App\Services\Payroll;

use App\Models\AppNotification;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Notifications\FcmHttpClient;
use App\Support\NotificationRoutes;

final class PayrollNotifier
{
    public function __construct(
        private readonly FcmHttpClient $fcm = new FcmHttpClient,
    ) {}

    public function send(User $user, string $type, string $title, string $body, string $mobileRoute, string $webRoute, string $dedupe): void
    {
        if ($user->is_active !== true) {
            return;
        }

        $mobile = $user->isFinanceTeam() ? '' : NotificationRoutes::mobile($mobileRoute);
        $notification = AppNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => [
                    'type' => $type,
                    'route' => $mobile,
                    'web_route' => $webRoute,
                ],
            ],
        );

        if (! $notification->wasRecentlyCreated || $user->isFinanceTeam()) {
            return;
        }

        $tokens = DeviceToken::query()->where('user_id', $user->id)->pluck('token')->all();
        $this->fcm->sendToTokens($tokens, [
            'title' => $title,
            'body' => $body,
        ], $notification->data ?? []);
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
