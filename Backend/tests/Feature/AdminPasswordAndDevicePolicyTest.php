<?php

use App\Exceptions\DeviceRegisteredException;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Filament\Resources\OrgUsers\Pages\ListOrgUsers;
use App\Models\User;
use App\Models\UserDevicePolicyAudit;
use App\Models\UserPasswordResetAudit;
use App\Services\Auth\AdminPasswordManagementService;
use App\Services\Auth\UserDevicePolicyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('lets only admin reset a password and shows the temporary password once', function () {
    $org = seedOrg();
    $target = $org['userA'];
    $originalHash = $target->password;

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->assertDontSee('Password Management')
        ->assertDontSee('Device Registration ON');

    $this->actingAs($org['director']);
    expect(fn () => app(AdminPasswordManagementService::class)->reset($org['director'], $target, 'Director@123', true))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    $temporary = app(AdminPasswordManagementService::class)->reset($org['admin'], $target->fresh(), 'Director@123', true);

    expect($temporary)->not->toBe('')
        ->and($target->fresh()->password)->not->toBe($originalHash)
        ->and(Hash::check($temporary, $target->fresh()->password))->toBeTrue()
        ->and($target->fresh()->must_change_password)->toBeTrue()
        ->and(UserPasswordResetAudit::query()->where('user_id', $target->id)->count())->toBe(1)
        ->and(json_encode(UserPasswordResetAudit::query()->first()?->getAttributes()))->not->toContain($temporary);

    $this->postJson('/api/login', [
        'login_id' => $target->login_id,
        'password' => $temporary,
        'device_id' => 'reset-phone',
    ])->assertOk()->assertJsonPath('user.must_change_password', true);

    $this->postJson('/api/login', [
        'login_id' => $target->login_id,
        'password' => 'Employee@123',
        'device_id' => 'reset-phone',
    ])->assertStatus(422);
});

it('does not expose password hashes in team management or api lists', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin/users')
        ->assertOk()
        ->assertDontSee($org['director']->password)
        ->assertSee('Password Management');

    $this->actingAs($org['admin'])
        ->get('/admin/users/'.$org['director']->id.'/edit')
        ->assertOk()
        ->assertDontSee($org['director']->password)
        ->assertSee('The current password cannot be retrieved')
        ->assertSee('ON – Device Registration Required');
});

it('rejects password reset without admin reauthentication or confirmation', function () {
    $org = seedOrg();

    expect(fn () => app(AdminPasswordManagementService::class)->reset($org['admin'], $org['userA'], 'wrong-password', true))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    expect(fn () => app(AdminPasswordManagementService::class)->reset($org['admin'], $org['userA'], 'Director@123', false))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('invalidates sessions and reset tokens after an admin password reset', function () {
    $org = seedOrg();
    $login = $this->postJson('/api/login', [
        'login_id' => $org['userA']->login_id,
        'password' => 'Employee@123',
        'device_id' => 'session-phone',
    ])->assertOk();

    DB::table('password_reset_tokens')->insert([
        'email' => $org['userA']->email,
        'token' => 'outstanding-reset',
        'created_at' => now(),
    ]);

    app(AdminPasswordManagementService::class)->reset($org['admin'], $org['userA']->fresh(), 'Director@123', true);

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertUnauthorized();

    expect(DB::table('password_reset_tokens')->where('email', $org['userA']->email)->exists())->toBeFalse();
});

it('keeps existing users on device registration and bypasses only device rules when off', function () {
    $org = seedOrg();
    $user = $org['userA'];
    $other = $org['centerManager'];

    expect($user->fresh()->deviceRegistrationRequired())->toBeTrue()
        ->and($user->fresh()->shouldLockMobileDevice())->toBeTrue();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-a',
    ])->assertOk();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-b',
    ])->assertForbidden()->assertJsonPath('code', DeviceRegisteredException::CODE);

    app(UserDevicePolicyService::class)->set($org['admin'], $user->fresh(), false, true);

    expect($user->fresh()->active_mobile_device_id)->toBe('device-a')
        ->and($other->fresh()->deviceRegistrationRequired())->toBeTrue()
        ->and(UserDevicePolicyAudit::query()->where('user_id', $user->id)->count())->toBe(1);

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'wrong',
        'device_id' => 'device-b',
    ])->assertStatus(422);

    $offLogin = $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-b',
    ])->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('device-a');

    $this->withToken($offLogin->json('token'))
        ->withHeader('X-Device-Id', 'device-b')
        ->getJson('/api/me')
        ->assertOk();

    $this->postJson('/api/login', [
        'login_id' => $other->login_id,
        'password' => 'CenterMgr@123',
        'device_id' => 'other-a',
    ])->assertOk();

    $this->postJson('/api/login', [
        'login_id' => $other->login_id,
        'password' => 'CenterMgr@123',
        'device_id' => 'other-b',
    ])->assertForbidden();
});

it('restores device restrictions when registration is turned back on and preserves history', function () {
    $org = seedOrg();
    $user = $org['userA'];

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-a',
    ])->assertOk();

    app(UserDevicePolicyService::class)->set($org['admin'], $user->fresh(), false, true);
    $offLogin = $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-b',
    ])->assertOk();

    app(UserDevicePolicyService::class)->set($org['admin'], $user->fresh(), true, true);

    expect($user->fresh()->active_mobile_device_id)->toBe('device-a');

    $this->withToken($offLogin->json('token'))
        ->withHeader('X-Device-Id', 'device-b')
        ->getJson('/api/me')
        ->assertUnauthorized();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-b',
    ])->assertForbidden()->assertJsonPath('code', DeviceRegisteredException::CODE);

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => 'Employee@123',
        'device_id' => 'device-a',
    ])->assertOk();
});

it('prevents unauthorized roles from changing device policy', function () {
    $org = seedOrg();

    expect(fn () => app(UserDevicePolicyService::class)->set($org['director'], $org['userA'], false, true))
        ->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);

    Livewire::actingAs($org['admin'])
        ->test(EditOrgUser::class, ['record' => $org['director']->id])
        ->assertSee('Device Registration')
        ->assertSee('Password Management');

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->assertDontSee('OFF – Device Registration Not Required');
});

it('preserves play review device exemptions', function () {
    $org = seedOrg();
    $org['director']->forceFill([
        'is_play_review' => true,
        'device_registration_enabled' => false,
    ])->save();

    $this->postJson('/api/login', [
        'login_id' => $org['director']->login_id,
        'password' => 'Director@123',
        'device_id' => 'play-a',
    ])->assertOk();

    $this->postJson('/api/login', [
        'login_id' => $org['director']->login_id,
        'password' => 'Director@123',
        'device_id' => 'play-b',
    ])->assertOk();
});
