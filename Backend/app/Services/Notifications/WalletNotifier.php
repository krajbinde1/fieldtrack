<?php

namespace App\Services\Notifications;

use App\Models\AppNotification;
use App\Models\Center;
use App\Models\DeviceToken;
use App\Models\User;
use App\Support\NotificationRoutes;
use Illuminate\Support\Collection;

final class WalletNotifier
{
    public function __construct(
        private readonly FcmHttpClient $fcm = new FcmHttpClient,
    ) {}

    /**
     * @param  Collection<int, User>  $users
     * @param  array<string, string>  $extra
     */
    public function notifyUsers(Collection $users, string $type, string $dedupe, string $title, string $body, string $route, array $extra = []): void
    {
        $users->unique('id')->each(function (User $user) use ($type, $dedupe, $title, $body, $route, $extra): void {
            $this->notify($user, $type, $dedupe.':'.$user->id, $title, $body, $route, $extra);
        });
    }

    /**
     * @param  array<string, string>  $extra
     */
    public function notify(User $user, string $type, string $dedupe, string $title, string $body, string $route, array $extra = []): void
    {
        if ($user->is_active !== true) {
            return;
        }

        $mobile = $user->isFinanceTeam() ? '' : NotificationRoutes::mobile($route);
        $data = ['type' => $type, 'route' => $mobile] + $extra;
        if (! isset($data['web_route']) && str_starts_with($route, '/admin')) {
            $data['web_route'] = $route;
        }

        $notification = AppNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupe],
            [
                'user_id' => $user->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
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
     * @return Collection<int, User>
     */
    public function managers(Center $center): Collection
    {
        $center->loadMissing(['centerManagers', 'primaryCenterManager']);
        $managers = $center->centerManagers
            ->filter(fn (User $user): bool => $user->is_active && $user->isCenterManager() && ! $user->isCenterLogin());

        $primary = $center->primaryCenterManager;
        if ($primary instanceof User && $primary->is_active && $primary->isCenterManager() && ! $primary->isCenterLogin()) {
            $managers->push($primary);
        }

        return $managers->unique('id')->values();
    }

    /**
     * @return Collection<int, User>
     */
    public function watchers(Center $center): Collection
    {
        $center->loadMissing(['coordinators', 'directors']);

        return $this->managers($center)
            ->merge($center->coordinators->where('is_active', true))
            ->merge($center->directors->where('is_active', true))
            ->unique('id')
            ->values();
    }
}
