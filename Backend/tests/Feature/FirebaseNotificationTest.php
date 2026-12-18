<?php

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use App\Services\Notifications\FcmHttpClient;
use App\Services\Payroll\PayrollNotifier;
use App\Support\NotificationRoutes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config([
        'firebase.enabled' => false,
        'firebase.project_id' => '',
        'firebase.credentials' => '',
    ]);
    Cache::flush();
});

afterEach(function () {
    $path = storage_path('framework/testing-firebase.json');
    if (is_file($path)) {
        unlink($path);
    }
});

it('keeps in-app notifications when firebase is disabled or credentials are missing', function () {
    Http::fake();
    $user = User::factory()->create(['role' => UserRole::Director->value]);
    DeviceToken::query()->create([
        'user_id' => $user->id,
        'token' => str_repeat('a', 40),
        'platform' => 'android',
        'installation_id' => 'install-1',
    ]);

    app(PayrollNotifier::class)->send(
        $user,
        'payroll_approved',
        'Payroll approved',
        'The salary sheet was approved.',
        '/payroll/approvals',
        '/admin/payroll?section=approvals',
        'payroll-approved:1',
    );

    expect(AppNotification::query()->where('user_id', $user->id)->count())->toBe(1);
    Http::assertNothingSent();

    config([
        'firebase.enabled' => true,
        'firebase.project_id' => 'skillnexus-e0408',
        'firebase.credentials' => 'C:/missing/skillnexus-firebase-admin.json',
    ]);
    expect(app(FcmHttpClient::class)->isConfigured())->toBeFalse();
});

it('registers, refreshes, and isolates device tokens for the authenticated user', function () {
    $user = User::factory()->create([
        'role' => UserRole::Director->value,
        'active_mobile_device_id' => 'install-1',
    ]);
    $other = User::factory()->create([
        'role' => UserRole::CenterManager->value,
        'active_mobile_device_id' => 'install-2',
    ]);
    $token = str_repeat('b', 40);
    DeviceToken::query()->create([
        'user_id' => $other->id,
        'token' => $token,
        'platform' => 'android',
        'installation_id' => 'install-2',
    ]);

    $this->postJson('/api/device-tokens', [])->assertUnauthorized();

    Sanctum::actingAs($user);

    $this->postJson('/api/device-tokens', [
        'token' => $token,
        'platform' => 'android',
        'device_name' => 'Android',
        'installation_id' => 'someone-else',
    ])->assertStatus(422);

    $this->postJson('/api/device-tokens', [
        'token' => $token,
        'platform' => 'android',
        'device_name' => 'Android',
        'installation_id' => 'install-1',
    ])->assertOk();

    expect(DeviceToken::query()->where('token', $token)->count())->toBe(1)
        ->and(DeviceToken::query()->where('token', $token)->value('user_id'))->toBe($user->id);

    $this->postJson('/api/device-tokens', [
        'token' => $token,
        'platform' => 'android',
        'device_name' => 'Android',
        'installation_id' => 'install-1',
    ])->assertOk();

    expect(DeviceToken::query()->where('token', $token)->count())->toBe(1)
        ->and(DeviceToken::query()->where('token', $token)->value('last_used_at'))->not->toBeNull();

    $this->deleteJson('/api/device-tokens', [
        'token' => $token,
        'installation_id' => 'install-2',
    ])->assertStatus(422);

    $this->deleteJson('/api/device-tokens', [
        'token' => $token,
        'installation_id' => 'install-1',
    ])->assertOk();

    expect(DeviceToken::query()->where('token', $token)->exists())->toBeFalse();
});

it('lets the finance team register a mobile device and removes tokens on logout', function () {
    $finance = User::factory()->create(['role' => UserRole::FinanceTeam->value, 'is_active' => true]);
    Sanctum::actingAs($finance);
    $this->postJson('/api/device-tokens', [
        'token' => str_repeat('c', 40),
        'installation_id' => 'install-finance',
    ])->assertOk();
    expect(DeviceToken::query()->where('user_id', $finance->id)->exists())->toBeTrue();

    $projectHead = User::factory()->create(['role' => UserRole::ProjectHead->value, 'is_active' => true]);
    Sanctum::actingAs($projectHead);
    $this->postJson('/api/device-tokens', [
        'token' => str_repeat('g', 40),
        'installation_id' => 'install-project-head',
    ])->assertForbidden();

    $director = User::factory()->create([
        'role' => UserRole::Director->value,
        'active_mobile_device_id' => 'install-1',
    ]);
    $token = str_repeat('d', 40);
    DeviceToken::query()->create([
        'user_id' => $director->id,
        'token' => $token,
        'platform' => 'android',
        'installation_id' => 'install-1',
    ]);

    app(MobileSessionService::class)->endSession($director);
    expect(DeviceToken::query()->where('user_id', $director->id)->exists())->toBeFalse();
});

it('sends payroll push without salary or bank details and keeps finance on the web inbox', function () {
    [$path] = firebaseTestCredentials();
    config([
        'firebase.enabled' => true,
        'firebase.project_id' => 'skillnexus-e0408',
        'firebase.credentials' => $path,
    ]);
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
        'https://fcm.googleapis.com/*' => Http::response(['name' => 'projects/skillnexus-e0408/messages/1']),
    ]);

    $manager = User::factory()->create(['role' => UserRole::CenterManager->value]);
    $finance = User::factory()->create(['role' => UserRole::FinanceTeam->value]);
    DeviceToken::query()->create([
        'user_id' => $manager->id,
        'token' => str_repeat('e', 40),
        'platform' => 'android',
        'installation_id' => 'install-manager',
    ]);
    DeviceToken::query()->create([
        'user_id' => $finance->id,
        'token' => str_repeat('f', 40),
        'platform' => 'android',
        'installation_id' => 'install-finance',
    ]);

    $notifier = app(PayrollNotifier::class);
    $notifier->send($manager, 'salary_payment_completed', 'Salary payment recorded', 'Your salary payment was recorded.', '/payroll/slips', '/admin/payroll?section=history', 'salary-paid:9');
    $notifier->send($manager, 'salary_payment_completed', 'Salary payment recorded', 'Your salary payment was recorded.', '/payroll/slips', '/admin/payroll?section=history', 'salary-paid:9');
    $notifier->send($finance, 'salary_payment_pending', 'Salary payment pending', 'An approved salary sheet is waiting for payment.', '/payroll', '/admin/payroll?section=payments', 'payroll-pay:9');

    $managerNotice = AppNotification::query()->where('user_id', $manager->id)->firstOrFail();
    $financeNotice = AppNotification::query()->where('user_id', $finance->id)->firstOrFail();
    expect($managerNotice->body)->not->toContain('account')
        ->and($managerNotice->body)->not->toMatch('/\d{6,}/')
        ->and($managerNotice->data['route'])->toBe('/payroll/slips')
        ->and($financeNotice->data['route'])->toBe('')
        ->and($financeNotice->data['web_route'])->toBe('/admin/payroll?section=payments');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->url() === 'https://fcm.googleapis.com/v1/projects/skillnexus-e0408/messages:send'
        && ($request['message']['token'] ?? null) === str_repeat('e', 40)
        && ($request['message']['android']['notification']['channel_id'] ?? null) === NotificationRoutes::PAYROLL);
});

it('removes only a permanently invalid registration', function () {
    [$path] = firebaseTestCredentials();
    config([
        'firebase.enabled' => true,
        'firebase.project_id' => 'skillnexus-e0408',
        'firebase.credentials' => $path,
    ]);
    $user = User::factory()->create(['role' => UserRole::Director->value]);
    $invalid = str_repeat('g', 40);
    $temporary = str_repeat('h', 40);
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => $invalid, 'platform' => 'android', 'installation_id' => 'install-1']);
    DeviceToken::query()->create(['user_id' => $user->id, 'token' => $temporary, 'platform' => 'android', 'installation_id' => 'install-1']);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 3600]),
        'https://fcm.googleapis.com/*' => function ($request) use ($invalid) {
            if (($request['message']['token'] ?? null) === $invalid) {
                return Http::response([
                    'error' => [
                        'status' => 'NOT_FOUND',
                        'message' => 'Requested entity was not found.',
                        'details' => [['errorCode' => 'UNREGISTERED']],
                    ],
                ], 404);
            }

            return Http::response(['error' => ['status' => 'UNAVAILABLE']], 503);
        },
    ]);

    app(FcmHttpClient::class)->sendToTokens([$invalid, $temporary], [
        'title' => 'Task assigned',
        'body' => 'A task was assigned.',
    ], ['type' => 'task_assigned', 'route' => '/tasks']);

    expect(DeviceToken::query()->where('token', $invalid)->exists())->toBeFalse()
        ->and(DeviceToken::query()->where('token', $temporary)->exists())->toBeTrue();
});

function firebaseTestCredentials(): array
{
    $path = storage_path('framework/testing-firebase.json');
    file_put_contents($path, json_encode([
        'type' => 'service_account',
        'project_id' => 'skillnexus-e0408',
        'client_email' => 'firebase-test@example.com',
    ]));
    Cache::put('firebase.messaging.token.'.hash('sha256', $path), 'test-token', now()->addHour());

    return [$path];
}
