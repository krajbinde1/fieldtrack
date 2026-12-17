<?php

use App\Models\AccountDeletionRequest;
use App\Models\Attendance;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Laravel\Sanctum\Sanctum;

it('publishes the privacy draft locally without deleting workforce records', function () {
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('even when the app is closed or not in use', false)
        ->assertSee('not been published', false);
});

it('records an in-app account deletion request and keeps payroll-related attendance', function () {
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

    expect(AccountDeletionRequest::query()->where('user_id', $org['userA']->id)->where('status', 'pending')->exists())->toBeTrue();
    expect(User::query()->whereKey($org['userA']->id)->exists())->toBeTrue();
    expect(Attendance::query()->whereKey($attendance->id)->exists())->toBeTrue();
});

it('records a web deletion request without removing the login', function () {
    $org = seedOrg();

    $this->post('/privacy/account-deletion', [
        'login_id' => $org['userA']->login_id,
        'statement' => 'Please review this request.',
    ])->assertOk()->assertSee('not deleted automatically', false);

    expect(User::query()->whereKey($org['userA']->id)->exists())->toBeTrue();
    expect(AccountDeletionRequest::query()->where('login_id', $org['userA']->login_id)->where('channel', 'web')->exists())->toBeTrue();
});
