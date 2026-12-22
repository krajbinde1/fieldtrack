<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Models\DeviceToken;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Support\NotificationRoutes;
use Illuminate\Support\Collection;

final class ExpensePushNotifier
{
    public function __construct(
        private readonly FcmHttpClient $fcm = new FcmHttpClient,
    ) {}

    /**
     * @param  Collection<int, User>  $users
     */
    public function notifyUsers(Collection $users, ExpenseClaim $claim, string $type, string $title, string $body, string $route): void
    {
        $users->unique('id')->each(function (User $user) use ($claim, $type, $title, $body, $route): void {
            $this->store($user, $claim, $type, $title, $body, $route);
        });
    }

    public function notifyUser(User $user, ExpenseClaim $claim, string $type, string $title, string $body, string $route): void
    {
        $this->store($user, $claim, $type, $title, $body, $route);
    }

    private function store(User $user, ExpenseClaim $claim, string $type, string $title, string $body, string $route): void
    {
        if ($user->is_active !== true) {
            return;
        }

        $claim->loadMissing('center');
        if ($claim->center?->is_play_review && ! $user->is_play_review) {
            return;
        }

        $key = $type.':'.$claim->id.':'.$user->id;
        $mobile = $user->isFinanceTeam()
            ? '/finance/expenses/'.$claim->id
            : NotificationRoutes::mobile($route);
        $data = [
            'type' => $type,
            'expense_claim_id' => (string) $claim->id,
            'claim_no' => $claim->claimNumber(),
            'route' => $mobile,
        ];
        if (str_starts_with($route, '/admin')) {
            $data['web_route'] = $route;
        }

        $notification = AppNotification::query()->firstOrCreate(
            ['dedupe_key' => $key],
            [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
            ],
        );

        if (! $notification->wasRecentlyCreated) {
            return;
        }

        $data['app_notification_id'] = (string) $notification->id;
        $data['dedupe_key'] = $key;
        if (in_array($type, ExpenseApprovalAlertService::ACTIONABLE_TYPES, true)) {
            $data['approval_alert'] = '1';
        }

        $tokens = DeviceToken::query()->where('user_id', $user->id)->pluck('token')->all();
        $this->fcm->sendToTokens($tokens, [
            'title' => $title,
            'body' => $body,
        ], $data);
    }
}
