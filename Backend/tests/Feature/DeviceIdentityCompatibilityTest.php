<?php

use App\Exceptions\DeviceRegisteredException;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use App\Services\Auth\UserDevicePolicyService;
use Illuminate\Support\Facades\Log;

it('keeps a legacy registered uuid and accepts the same phone after it also sends a stable android id', function () {
    $user = seedOrg()['userA'];

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'legacy-phone-uuid',
    ])->assertOk();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:a1b2c3d4e5f60718',
        'legacy_device_id' => 'legacy-phone-uuid',
        'stable_device_id' => 'aid:a1b2c3d4e5f60718',
    ])->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('legacy-phone-uuid')
        ->and($user->fresh()->active_mobile_stable_device_id)->toBe('aid:a1b2c3d4e5f60718');

    $login = $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:a1b2c3d4e5f60718',
        'stable_device_id' => 'aid:a1b2c3d4e5f60718',
    ])->assertOk();

    $this->withToken($login->json('token'))
        ->withHeaders([
            'X-Device-Id' => 'aid:a1b2c3d4e5f60718',
            'X-Stable-Device-Id' => 'aid:a1b2c3d4e5f60718',
        ])
        ->getJson('/api/me')
        ->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('legacy-phone-uuid');
});

it('does not trust a stable android id against a legacy registration until the old installation id is proven', function () {
    $user = seedOrg()['userA'];
    $user->forceFill(['active_mobile_device_id' => 'legacy-phone-uuid'])->save();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:ffffffffffffffff',
        'stable_device_id' => 'aid:ffffffffffffffff',
    ])->assertForbidden()
        ->assertJsonPath('code', DeviceRegisteredException::CODE);

    expect($user->fresh()->active_mobile_device_id)->toBe('legacy-phone-uuid')
        ->and($user->fresh()->active_mobile_stable_device_id)->toBeNull();
});

it('blocks a different stable android id after the registered phone has been linked', function () {
    $user = seedOrg()['userA'];
    $user->forceFill([
        'active_mobile_device_id' => 'legacy-phone-uuid',
        'active_mobile_stable_device_id' => 'aid:a1b2c3d4e5f60718',
    ])->save();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:bbbbbbbbbbbbbbbb',
        'stable_device_id' => 'aid:bbbbbbbbbbbbbbbb',
    ])->assertForbidden()
        ->assertJsonPath('message', DeviceRegisteredException::MESSAGE);

    expect($user->fresh()->active_mobile_device_id)->toBe('legacy-phone-uuid')
        ->and($user->fresh()->active_mobile_stable_device_id)->toBe('aid:a1b2c3d4e5f60718');
});

it('skips device mismatch when registration is off and restores the original device when turned back on', function () {
    $org = seedOrg();
    $user = $org['userA'];
    $user->forceFill([
        'active_mobile_device_id' => 'legacy-phone-uuid',
        'active_mobile_stable_device_id' => 'aid:a1b2c3d4e5f60718',
    ])->save();

    app(UserDevicePolicyService::class)->set($org['admin'], $user->fresh(), false, true);

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:bbbbbbbbbbbbbbbb',
        'stable_device_id' => 'aid:bbbbbbbbbbbbbbbb',
    ])->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('legacy-phone-uuid')
        ->and($user->fresh()->active_mobile_stable_device_id)->toBe('aid:a1b2c3d4e5f60718');

    app(UserDevicePolicyService::class)->set($org['admin'], $user->fresh(), true, true);

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:bbbbbbbbbbbbbbbb',
        'stable_device_id' => 'aid:bbbbbbbbbbbbbbbb',
    ])->assertForbidden();
});

it('clears both registered identifiers on admin device reset and binds the next phone once', function () {
    $user = seedOrg()['userA'];
    $user->forceFill([
        'active_mobile_device_id' => 'legacy-phone-uuid',
        'active_mobile_stable_device_id' => 'aid:a1b2c3d4e5f60718',
    ])->save();

    app(MobileSessionService::class)->resetDevice($user->fresh());

    expect($user->fresh()->active_mobile_device_id)->toBeNull()
        ->and($user->fresh()->active_mobile_stable_device_id)->toBeNull();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:cccccccccccccccc',
        'stable_device_id' => 'aid:cccccccccccccccc',
    ])->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('aid:cccccccccccccccc')
        ->and($user->fresh()->active_mobile_stable_device_id)->toBe('aid:cccccccccccccccc');
});

it('logs a hashed mismatch reason without writing the raw device identifier', function () {
    Log::spy();
    $user = seedOrg()['userA'];
    $user->forceFill(['active_mobile_device_id' => 'legacy-phone-uuid'])->save();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'aid:ffffffffffffffff',
    ])->assertForbidden();

    Log::shouldHaveReceived('info')->withArgs(function (string $message, array $context): bool {
        return $message === 'mobile_device_identity'
            && ($context['reason'] ?? null) === 'bound_mismatch'
            && ! str_contains(json_encode($context), 'legacy-phone-uuid')
            && ! str_contains(json_encode($context), 'aid:ffffffffffffffff')
            && filled($context['bound_fp'] ?? null);
    })->atLeast()->once();
});
