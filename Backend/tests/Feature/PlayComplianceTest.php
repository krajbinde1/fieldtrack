<?php

use App\Models\AccountDeletionRequest;
use App\Models\Attendance;
use App\Models\DeviceToken;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Support\AttendanceCalendar;
use Laravel\Sanctum\Sanctum;

it('serves the privacy policy without a login', function () {
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('even when the app is closed or not in use', false)
        ->assertSee('support@codevizor.com', false)
        ->assertSee('+91 9145433001', false)
        ->assertSee('not claimed', false)
        ->assertDontSee('Emp A', false);
});

it('serves the public deletion form without a login', function () {
    $this->get('/privacy/account-deletion')
        ->assertOk()
        ->assertSee('Registered mobile number or email', false)
        ->assertSee('support@codevizor.com', false)
        ->assertDontSee('Emp A', false);
});

it('records an in-app deletion request and keeps the attendance record', function () {
    $org = seedOrg();
    $attendance = Attendance::create([
        'employee_id' => $org['empA']->id,
        'attendance_date' => AttendanceCalendar::today()->toDateString(),
        'punch_in_time' => '09:00:00',
        'punch_in_latitude' => 18.52,
        'punch_in_longitude' => 73.85,
        'attendance_status' => 'Punched In',
        'approval_status' => 'Pending',
    ]);

    Sanctum::actingAs($org['userA']);

    $this->postJson('/api/account-deletion-requests')
        ->assertOk()
        ->assertJsonPath('success', true);

    $request = AccountDeletionRequest::query()->where('user_id', $org['userA']->id)->first();
    expect($request)->not->toBeNull();
    expect($request->status)->toBe(AccountDeletionRequest::STATUS_PENDING_REVIEW);
    expect($request->status)->not->toBe('completed');
    expect(User::query()->whereKey($org['userA']->id)->value('is_active'))->toBeTrue();
    expect(Attendance::query()->whereKey($attendance->id)->exists())->toBeTrue();
});

it('does not link a public deletion request when the contact does not match', function () {
    $org = seedOrg();

    $this->post('/privacy/account-deletion', [
        'login_id' => $org['userA']->login_id,
        'contact' => 'not-a-registered-contact',
        'statement' => 'Please review this request.',
    ])->assertOk()
        ->assertSee('does not show whether an account was found', false)
        ->assertDontSee('Emp A', false)
        ->assertDontSee('empa@test.local', false);

    $request = AccountDeletionRequest::query()->where('login_id', $org['userA']->login_id)->first();
    expect($request->user_id)->toBeNull();
    expect($request->status)->toBe(AccountDeletionRequest::STATUS_IDENTITY_UNVERIFIED);
    expect($org['userA']->refresh()->is_active)->toBeTrue();
});

it('matches a public deletion request without showing the employee record', function () {
    $org = seedOrg();

    $this->post('/privacy/account-deletion', [
        'login_id' => $org['userA']->login_id,
        'contact' => '9000000001',
    ])->assertOk()
        ->assertDontSee('Emp A', false)
        ->assertDontSee('empa@test.local', false);

    $request = AccountDeletionRequest::query()->where('user_id', $org['userA']->id)->first();
    expect($request->status)->toBe(AccountDeletionRequest::STATUS_PENDING_REVIEW);
    expect($request->identity_verified_at)->not->toBeNull();
    expect($org['userA']->refresh()->is_active)->toBeTrue();
});

it('deactivates a matched login without deleting attendance or completing deletion', function () {
    $org = seedOrg();
    $attendance = Attendance::create([
        'employee_id' => $org['empA']->id,
        'attendance_date' => AttendanceCalendar::today()->toDateString(),
        'punch_in_time' => '09:00:00',
        'punch_in_latitude' => 18.52,
        'punch_in_longitude' => 73.85,
        'attendance_status' => 'Punched In',
        'approval_status' => 'Pending',
    ]);
    $org['userA']->createToken('employee-mobile');
    $org['userA']->forceFill(['active_mobile_device_id' => 'device-1'])->save();
    DeviceToken::query()->create([
        'user_id' => $org['userA']->id,
        'token' => 'test-device-token',
        'platform' => 'android',
    ]);

    Sanctum::actingAs($org['userA']);
    $this->postJson('/api/account-deletion-requests')->assertOk();

    $request = AccountDeletionRequest::query()->where('user_id', $org['userA']->id)->first();
    app(AccountDeletionService::class)->approveDeactivation($request, $org['admin'], 'Identity checked with the registered mobile number.');

    $request->refresh();
    $org['userA']->refresh();
    expect($request->status)->toBe(AccountDeletionRequest::STATUS_DEACTIVATED);
    expect($request->status)->not->toBe('completed');
    expect($org['userA']->is_active)->toBeFalse();
    expect($org['userA']->active_mobile_device_id)->toBeNull();
    expect($org['userA']->tokens()->count())->toBe(0);
    expect(DeviceToken::query()->where('user_id', $org['userA']->id)->count())->toBe(0);
    expect(Attendance::query()->whereKey($attendance->id)->exists())->toBeTrue();
    expect($org['empA']->refresh()->full_name)->toBe('Emp A');
    expect($request->events()->where('action', 'deletion_not_completed')->exists())->toBeTrue();
});

it('rejects an unmatched request without deactivating a guessed login', function () {
    $org = seedOrg();
    $this->post('/privacy/account-deletion', [
        'login_id' => $org['userA']->login_id,
        'contact' => 'someone-else@example.com',
    ])->assertOk();

    $request = AccountDeletionRequest::query()->where('login_id', $org['userA']->login_id)->first();
    expect(fn () => app(AccountDeletionService::class)->approveDeactivation($request, $org['admin'], 'Trying to approve an unmatched request.'))
        ->toThrow(Illuminate\Validation\ValidationException::class);

    app(AccountDeletionService::class)->reject($request, $org['admin'], 'Contact did not match the registered mobile number or email.');

    expect($request->refresh()->status)->toBe(AccountDeletionRequest::STATUS_REJECTED);
    expect($request->decision_reason)->toContain('did not match');
    expect($org['userA']->refresh()->is_active)->toBeTrue();
});
