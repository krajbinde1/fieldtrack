<?php

use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Pages\DeviceManagement;
use App\Models\Attendance;
use App\Models\DeviceResetLog;
use App\Models\DeviceToken;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Auth\MobileSessionService;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function deviceManagementFinance(array $org): User
{
    $finance = User::query()->create([
        'name' => 'Finance User',
        'email' => 'finance-device@test.local',
        'login_id' => '9876500099',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);

    return $finance;
}

it('lists every mobile login role except admin, including registered and unregistered users', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, '9876500001', 'Rameshwar Surung');
    $finance = deviceManagementFinance($org);
    $coordinator->forceFill(['active_mobile_device_id' => 'coord-phone'])->save();
    $org['userA']->forceFill(['active_mobile_device_id' => 'emp-phone'])->save();

    $org['empA']->update([
        'staff_role' => CenterStaffRole::Trainer->value,
        'designation' => 'Trainer',
    ]);

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->assertSuccessful()
        ->assertSee('Center Coordinator, Center Manager, QA Team, Finance Team, and Employee')
        ->assertCanSeeTableRecords([
            $org['director'],
            $org['projectHead'],
            $coordinator->fresh(),
            $org['centerManager'],
            $finance,
            $org['userA']->fresh(),
        ])
        ->assertCanNotSeeTableRecords([$org['admin']])
        ->assertSee('Rameshwar Surung')
        ->assertSee('9876500001')
        ->assertSee('coord-phone')
        ->assertSee('Registered')
        ->assertSee('Not registered')
        ->assertSee('Center A')
        ->assertSee('Employee · Trainer')
        ->assertSee('Reset Device');
});

it('searches device management by name, mobile number, and login ID', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, '9876500001', 'Rameshwar Surung');

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->searchTable('Rameshwar')
        ->assertCanSeeTableRecords([$coordinator])
        ->assertCanNotSeeTableRecords([$org['userA'], $org['director']])
        ->searchTable('9876500001')
        ->assertCanSeeTableRecords([$coordinator])
        ->assertCanNotSeeTableRecords([$org['userA']])
        ->searchTable('9000000001')
        ->assertCanSeeTableRecords([$org['userA']])
        ->assertCanNotSeeTableRecords([$coordinator])
        ->searchTable('projecthead')
        ->assertCanSeeTableRecords([$org['projectHead']])
        ->assertCanNotSeeTableRecords([$coordinator, $org['userA']]);
});

it('filters device management by role, center, and registration status', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, '9876500001', 'Rameshwar Surung');
    $finance = deviceManagementFinance($org);
    $coordinator->forceFill(['active_mobile_device_id' => 'coord-phone'])->save();
    $org['userA']->forceFill(['active_mobile_device_id' => 'emp-phone'])->save();

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->filterTable('role', UserRole::CenterCoordinator->value)
        ->assertCanSeeTableRecords([$coordinator->fresh()])
        ->assertCanNotSeeTableRecords([$org['director'], $org['projectHead'], $org['centerManager'], $finance, $org['userA']])
        ->filterTable('role', UserRole::FinanceTeam->value)
        ->assertCanSeeTableRecords([$finance])
        ->assertCanNotSeeTableRecords([$coordinator->fresh(), $org['userA']])
        ->filterTable('role', UserRole::Employee->value)
        ->assertCanSeeTableRecords([$org['userA']->fresh()])
        ->assertCanNotSeeTableRecords([$coordinator->fresh(), $finance])
        ->resetTableFilters()
        ->filterTable('center', $org['centerB']->id)
        ->assertCanSeeTableRecords([$org['director']])
        ->assertCanNotSeeTableRecords([$coordinator->fresh(), $org['centerManager'], $org['userA']->fresh(), $finance])
        ->resetTableFilters()
        ->filterTable('device_status', 'registered')
        ->assertCanSeeTableRecords([$coordinator->fresh(), $org['userA']->fresh()])
        ->assertCanNotSeeTableRecords([$org['director'], $org['projectHead'], $finance])
        ->filterTable('device_status', 'not_registered')
        ->assertCanSeeTableRecords([$org['director'], $org['projectHead'], $finance])
        ->assertCanNotSeeTableRecords([$coordinator->fresh(), $org['userA']->fresh()]);
});

it('lets admin reset a registered coordinator device and records the audit log', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, '9876500001', 'Rameshwar Surung');

    $login = $this->postJson('/api/login', [
        'login_id' => $coordinator->login_id,
        'password' => 'Coordinator@123',
        'device_id' => 'coord-old',
    ])->assertOk();

    $oldToken = $login->json('token');
    DeviceToken::query()->create([
        'user_id' => $coordinator->id,
        'token' => 'coord-device-token',
        'platform' => 'android',
    ]);

    $attendanceCount = Attendance::query()->count();
    $expenseCount = ExpenseClaim::query()->count();
    $employeeCount = Employee::query()->count();

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->assertCanSeeTableRecords([$coordinator->fresh()])
        ->callTableAction('resetDevice', $coordinator->fresh());

    expect($coordinator->fresh()->active_mobile_device_id)->toBeNull()
        ->and($coordinator->fresh()->active_mobile_session_id)->toBeNull()
        ->and($coordinator->tokens()->count())->toBe(0)
        ->and(DeviceToken::query()->where('user_id', $coordinator->id)->count())->toBe(0)
        ->and(Attendance::query()->count())->toBe($attendanceCount)
        ->and(ExpenseClaim::query()->count())->toBe($expenseCount)
        ->and(Employee::query()->count())->toBe($employeeCount)
        ->and($coordinator->fresh()->name)->toBe('Rameshwar Surung');

    $log = DeviceResetLog::query()->where('user_id', $coordinator->id)->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->reset_by)->toBe($org['admin']->id)
        ->and($log->previous_device_id)->toBe('coord-old')
        ->and($log->reason)->toBe('admin_reset');

    $this->app['auth']->forgetGuards();
    $this->withToken($oldToken)
        ->getJson('/api/me')
        ->assertUnauthorized();

    $this->postJson('/api/login', [
        'login_id' => $coordinator->login_id,
        'password' => 'Coordinator@123',
        'device_id' => 'coord-new',
    ])->assertOk();

    expect($coordinator->fresh()->active_mobile_device_id)->toBe('coord-new');

    $this->postJson('/api/login', [
        'login_id' => $coordinator->login_id,
        'password' => 'Coordinator@123',
        'device_id' => 'coord-old',
    ])->assertForbidden();
});

it('resets a registered device for every locked mobile role', function (UserRole $role) {
    $org = seedOrg();
    $user = match ($role) {
        UserRole::Director => $org['director'],
        UserRole::ProjectHead => $org['projectHead'],
        UserRole::CenterCoordinator => expenseCoordinator($org, '9876500001', 'Rameshwar Surung'),
        UserRole::CenterManager => $org['centerManager'],
        default => $org['userA'],
    };

    $password = match ($role) {
        UserRole::Director => 'Director@123',
        UserRole::ProjectHead => 'ProjectHead@123',
        UserRole::CenterCoordinator => 'Coordinator@123',
        UserRole::CenterManager => 'CenterMgr@123',
        default => 'Employee@123',
    };

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => $password,
        'device_id' => 'role-old',
    ])->assertOk();

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->callTableAction('resetDevice', $user->fresh());

    expect($user->fresh()->active_mobile_device_id)->toBeNull();

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => $password,
        'device_id' => 'role-new',
    ])->assertOk();

    expect($user->fresh()->active_mobile_device_id)->toBe('role-new');

    $this->postJson('/api/login', [
        'login_id' => $user->login_id,
        'password' => $password,
        'device_id' => 'role-old',
    ])->assertForbidden();
})->with([
    UserRole::Director,
    UserRole::ProjectHead,
    UserRole::CenterCoordinator,
    UserRole::CenterManager,
    UserRole::Employee,
]);

it('lists finance team users and can reset a bound finance device without unlocking admin web login', function () {
    $org = seedOrg();
    $finance = deviceManagementFinance($org);
    $finance->forceFill(['active_mobile_device_id' => 'finance-phone'])->save();

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->assertCanSeeTableRecords([$finance->fresh()])
        ->callTableAction('resetDevice', $finance->fresh());

    expect($finance->fresh()->active_mobile_device_id)->toBeNull()
        ->and($finance->fresh()->shouldLockMobileDevice())->toBeFalse();

    $this->actingAs($org['admin'])
        ->get('/admin/device-management')
        ->assertOk()
        ->assertSee('Finance Team');
});

it('does not show reset device for unregistered users', function () {
    $org = seedOrg();
    $coordinator = expenseCoordinator($org, '9876500001', 'Rameshwar Surung');

    Livewire::actingAs($org['admin'])
        ->test(DeviceManagement::class)
        ->assertCanSeeTableRecords([$coordinator])
        ->assertTableActionHidden('resetDevice', $coordinator);
});

it('keeps device management admin-only', function () {
    $org = seedOrg();

    Livewire::actingAs($org['director'])
        ->test(DeviceManagement::class)
        ->assertForbidden();

    $this->actingAs($org['admin'])
        ->get('/admin')
        ->assertOk();
});
