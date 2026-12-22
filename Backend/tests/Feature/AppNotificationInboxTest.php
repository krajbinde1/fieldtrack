<?php

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function notificationUser(string $loginId = 'notify-user'): User
{
    return User::query()->create([
        'name' => 'Notify User',
        'email' => $loginId.'@test.local',
        'login_id' => $loginId,
        'password' => Hash::make('Password@123'),
        'role' => UserRole::Director->value,
        'is_active' => true,
    ]);
}

function inboxNotification(User $user, string $key, bool $read = false): AppNotification
{
    return AppNotification::query()->create([
        'user_id' => $user->id,
        'type' => 'test_notice',
        'title' => 'Title '.$key,
        'body' => 'Body '.$key,
        'data' => ['route' => '/dashboard'],
        'dedupe_key' => 'test-'.$user->id.'-'.$key,
        'read_at' => $read ? now() : null,
    ]);
}

it('lists only the authenticated user inbox and supports unread filter', function () {
    $user = notificationUser();
    $other = notificationUser('other-user');
    inboxNotification($user, 'a');
    inboxNotification($user, 'b', read: true);
    inboxNotification($other, 'x');

    Sanctum::actingAs($user);

    $all = $this->getJson('/api/notifications')->assertOk()->json();
    expect($all['unread_count'])->toBe(1)
        ->and($all['data'])->toHaveCount(2);

    $unread = $this->getJson('/api/notifications?unread=1')->assertOk()->json();
    expect($unread['data'])->toHaveCount(1)
        ->and($unread['data'][0]['read'])->toBeFalse();
});

it('marks one read, marks all read, dismisses one, and dismisses all for the current user only', function () {
    $user = notificationUser();
    $other = notificationUser('peer');
    $mine = inboxNotification($user, 'mine-1');
    $mineRead = inboxNotification($user, 'mine-2', read: true);
    $peer = inboxNotification($other, 'peer-1');

    Sanctum::actingAs($user);

    $this->postJson("/api/notifications/{$mine->id}/read")
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($mine->fresh()->read_at)->not->toBeNull();

    $second = inboxNotification($user, 'mine-3');
    $this->postJson('/api/notifications/read-all')
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($second->fresh()->read_at)->not->toBeNull();

    $this->postJson("/api/notifications/{$mineRead->id}/dismiss")
        ->assertOk();

    expect($mineRead->fresh()->dismissed_at)->not->toBeNull();
    expect($peer->fresh()->dismissed_at)->toBeNull();

    $this->postJson('/api/notifications/dismiss-all')->assertOk();

    expect(AppNotification::query()->inboxVisible()->where('user_id', $user->id)->count())->toBe(0)
        ->and(AppNotification::query()->inboxVisible()->where('user_id', $other->id)->count())->toBe(1);
});

it('forbids cross-user notification actions', function () {
    $owner = notificationUser('owner');
    $intruder = notificationUser('intruder');
    $notification = inboxNotification($owner, 'private');

    Sanctum::actingAs($intruder);

    $this->postJson("/api/notifications/{$notification->id}/read")->assertForbidden();
    $this->postJson("/api/notifications/{$notification->id}/dismiss")->assertForbidden();
});