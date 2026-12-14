<?php

use App\Enums\AdmissionStatus;
use App\Enums\CenterStaffRole;
use App\Enums\ExpenseClaimStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\OrgUsers\Pages\ListOrgUsers;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\TeamMemberDeletionGuard;
use App\Support\LoginId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function adminActionEmployee(array $org, string $mobile, string $name, bool $assignCenter = false): array
{
    $employee = Employee::query()->create([
        'center_id' => $org['centerA']->id,
        'full_name' => $name,
        'mobile' => $mobile,
        'email' => $mobile.'@test.local',
        'status' => true,
        'staff_role' => CenterStaffRole::Mobilizer->value,
        'designation' => 'Mobilizer',
        'travel_km_rate' => 4,
        'monthly_km_limit' => 100,
    ]);
    $user = User::query()->create([
        'employee_id' => $employee->id,
        'name' => $name,
        'email' => $mobile.'@users.test',
        'login_id' => $mobile,
        'password' => Hash::make('Employee@123'),
        'role' => UserRole::Employee->value,
        'is_active' => true,
    ]);

    if ($assignCenter) {
        $employee->assignCenter($org['centerA']->id);
    }

    return [$employee->fresh('user'), $user->fresh()];
}

it('shows admin edit reset and delete for employees in every center', function () {
    $org = seedOrg();

    Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->call('setTeamCenterOpen', $org['centerB']->id, true)
        ->assertSee('Emp B')
        ->assertSee('Edit')
        ->assertSee('Reset Password')
        ->assertSee('Delete')
        ->assertSee('is-edit')
        ->assertSee('is-reset')
        ->assertSee('is-danger')
        ->assertSee("reviewTeamDeletion('employee', {$org['empB']->id})", false);

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->call('setTeamCenterOpen', $org['centerB']->id, true)
        ->assertDontSee('reviewTeamDeletion');
});

it('keeps the employee list and create pages closed to admin while opening edit', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get('/admin/center-users')->assertForbidden();
    $this->actingAs($org['admin'])->get('/admin/center-users/create')->assertForbidden();
    $this->actingAs($org['admin'])
        ->get('/admin/center-users/'.$org['empB']->id.'/edit')
        ->assertOk();
});

it('does not let a director open the employee edit page', function () {
    $org = seedOrg();

    $this->actingAs($org['director'])
        ->get('/admin/center-users/'.$org['empB']->id.'/edit')
        ->assertForbidden();
});

it('does not let a center manager open an employee edit page outside their center', function () {
    $org = seedOrg();

    $this->actingAs($org['centerManager'])
        ->get('/admin/center-users/'.$org['empB']->id.'/edit')
        ->assertNotFound();
});

it('lets admin edit an employee in any center without creating another account', function () {
    $org = seedOrg();
    $employee = $org['empB']->fresh('user');
    $account = $employee->user;
    $account->createToken('phone');
    $accounts = User::query()->count();

    Livewire::withQueryParams(['teamSearch' => 'Emp'])
        ->actingAs($org['admin'])
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->fillForm([
            'center_id' => $org['centerA']->id,
            'full_name' => 'Emp B Updated',
            'mobile' => '9000000099',
            'email' => 'empb-new@test.local',
            'login_id' => 'empb-login',
            'staff_role' => CenterStaffRole::Trainer->value,
            'status' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(OrgUserResource::getUrl('index').'?'.http_build_query([
            'open_center' => $org['centerA']->id,
            'teamSearch' => 'Emp',
        ]));

    $employee->refresh();
    $account->refresh();

    expect($employee->full_name)->toBe('Emp B Updated')
        ->and($employee->mobile)->toBe('9000000099')
        ->and($employee->email)->toBe('empb-new@test.local')
        ->and($employee->staff_role)->toBe(CenterStaffRole::Trainer->value)
        ->and($employee->center_id)->toBe($org['centerA']->id)
        ->and($employee->status)->toBeFalse()
        ->and($account->name)->toBe('Emp B Updated')
        ->and($account->email)->toBe('empb-new@test.local')
        ->and($account->login_id)->toBe('empb-login')
        ->and($account->is_active)->toBeFalse()
        ->and($account->role)->toBe(UserRole::Employee->value)
        ->and(Hash::check('Employee@123', $account->password))->toBeTrue()
        ->and(User::query()->count())->toBe($accounts)
        ->and($account->tokens()->count())->toBe(0);

    Livewire::actingAs($org['admin'])
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->fillForm(['login_id' => '9000000001'])
        ->call('save')
        ->assertHasFormErrors(['login_id']);

    expect(User::query()->where('login_id', 'empb-login')->count())->toBe(1);
});

it('rejects an admin role from the employee form', function () {
    $org = seedOrg();

    Livewire::actingAs($org['admin'])
        ->test(EditEmployee::class, ['record' => $org['empA']->id])
        ->fillForm(['staff_role' => UserRole::Admin->value])
        ->call('save')
        ->assertHasFormErrors(['staff_role']);

    expect($org['empA']->fresh()->staff_role)->not->toBe(UserRole::Admin->value);
});

it('lets admin reset an employee password and a center manager mobile password', function () {
    $org = seedOrg();
    $manager = User::query()->create([
        'name' => 'Mobile Manager',
        'email' => 'mobile-manager@test.local',
        'login_id' => '9876543210',
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);
    $manager->managedCenters()->attach($org['centerB']->id);

    Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->call('setTeamCenterOpen', $org['centerB']->id, true)
        ->call('resetHierarchyPassword', 'employee', $org['empB']->id)
        ->assertNotified(LoginId::defaultPasswordResetMessage('0002'))
        ->call('resetHierarchyPassword', 'manager', $manager->id)
        ->assertNotified(LoginId::defaultPasswordResetMessage('3210'));

    expect(Hash::check('0002', $org['empB']->user()->first()->password))->toBeTrue()
        ->and(Hash::check('3210', $manager->fresh()->password))->toBeTrue()
        ->and($org['empB']->user()->first()->login_id)->toBe('9000000002');

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->call('resetHierarchyPassword', 'employee', $org['empB']->id)
        ->assertForbidden();
});

it('permanently deletes an employee with no operational records and updates the team count', function () {
    $org = seedOrg();
    [$employee, $user] = adminActionEmployee($org, '9111111191', 'Spare Member', true);
    $user->createToken('phone');
    DB::table('sessions')->insert([
        'id' => 'spare-session',
        'user_id' => $user->id,
        'payload' => 'test',
        'last_activity' => time(),
    ]);
    DB::table('device_tokens')->insert([
        'user_id' => $user->id,
        'token' => 'spare-device',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $keptAttendance = Attendance::query()->create([
        'employee_id' => $org['empA']->id,
        'attendance_date' => '2026-11-21',
        'punch_in_time' => '09:00:00',
    ]);

    $component = Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->set('teamSearch', 'Center A')
        ->set('teamRole', CenterStaffRole::Mobilizer->value)
        ->call('setTeamCenterOpen', $org['centerA']->id, true);

    $before = collect($component->instance()->centerTeamCards()['centers'])->firstWhere('id', $org['centerA']->id);

    $component->call('reviewTeamDeletion', 'employee', $employee->id);
    $token = $component->get('pendingDeleteToken');
    $component->call('confirmTeamDeletion', $token)
        ->assertNotified('Employee deleted.')
        ->assertDontSee('Spare Member')
        ->assertSet('teamSearch', 'Center A')
        ->assertSet('teamRole', CenterStaffRole::Mobilizer->value)
        ->assertSet('openCenterIds', [(int) $org['centerA']->id]);

    $after = collect($component->instance()->centerTeamCards()['centers'])->firstWhere('id', $org['centerA']->id);

    expect(Employee::withTrashed()->find($employee->id))->toBeNull()
        ->and(User::query()->find($user->id))->toBeNull()
        ->and(DB::table('employee_center_assignments')->where('employee_id', $employee->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('device_tokens')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count())->toBe(0)
        ->and(Attendance::query()->find($keptAttendance->id))->not->toBeNull()
        ->and($org['empA']->fresh())->not->toBeNull()
        ->and($before['total'])->toBe($after['total'] + 1)
        ->and($after['active'])->toBe($before['active'] - 1);
});

it('blocks permanent deletion when related records exist and deactivates instead', function () {
    $org = seedOrg();
    [$employee, $user] = adminActionEmployee($org, '9111111192', 'History Member');
    $user->createToken('phone');
    DB::table('sessions')->insert([
        'id' => 'history-session',
        'user_id' => $user->id,
        'payload' => 'test',
        'last_activity' => time(),
    ]);
    $attendance = Attendance::query()->create([
        'employee_id' => $employee->id,
        'attendance_date' => '2026-11-22',
        'punch_in_time' => '09:00:00',
    ]);
    $attendance->delete();
    DB::table('employee_route_points')->insert([
        'attendance_id' => $attendance->id,
        'employee_id' => $employee->id,
        'local_uuid' => 'route-history-member',
        'latitude' => 18.52,
        'longitude' => 73.85,
        'recorded_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    ExpenseClaim::query()->create([
        'employee_id' => $employee->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $user->id,
        'claim_number' => 'EXP-HISTORY-1',
        'status' => ExpenseClaimStatus::PendingCenterManager->value,
        'payment_status' => 'unpaid',
        'current_level' => 1,
        'total_amount' => 120,
        'submitted_at' => now(),
    ]);
    Admission::query()->create([
        'scheme_id' => $org['projectA']->id,
        'center_id' => $org['centerA']->id,
        'employee_id' => $employee->id,
        'first_name' => 'History',
        'last_name' => 'Student',
        'full_name' => 'History Student',
        'status' => AdmissionStatus::Confirmed,
        'confirmed_at' => now(),
    ]);

    $component = Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->call('setTeamCenterOpen', $org['centerA']->id, true);
    $before = collect($component->instance()->centerTeamCards()['centers'])->firstWhere('id', $org['centerA']->id);

    $component->call('reviewTeamDeletion', 'employee', $employee->id)
        ->assertNotified(Employee::ADMIN_DELETE_BLOCKED_MESSAGE)
        ->assertSee(Employee::ADMIN_DELETE_BLOCKED_MESSAGE)
        ->assertSee('Attendance Records: 1')
        ->assertSee('Route Tracking: 1')
        ->assertSee('Expenses: 1')
        ->assertSee('Admissions: 1')
        ->assertSee('Deactivate instead')
        ->assertSet('openCenterIds', [(int) $org['centerA']->id]);

    expect(Employee::query()->find($employee->id))->not->toBeNull()
        ->and(User::query()->find($user->id))->not->toBeNull()
        ->and(Attendance::withTrashed()->find($attendance->id))->not->toBeNull()
        ->and(ExpenseClaim::query()->where('employee_id', $employee->id)->count())->toBe(1)
        ->and(Admission::query()->where('employee_id', $employee->id)->count())->toBe(1)
        ->and($employee->fresh()->deleteIfUnused())->toBeFalse();

    $component->call('deactivateBlockedMember')
        ->assertNotified('Employee deactivated.')
        ->assertSet('blockedDeleteNotice', '');

    $after = collect($component->instance()->centerTeamCards()['centers'])->firstWhere('id', $org['centerA']->id);
    $employee->refresh();
    $user->refresh();

    expect($employee->status)->toBeFalse()
        ->and($user->is_active)->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(Attendance::withTrashed()->find($attendance->id)?->employee_id)->toBe($employee->id)
        ->and(ExpenseClaim::query()->where('employee_id', $employee->id)->count())->toBe(1)
        ->and(Admission::query()->where('employee_id', $employee->id)->count())->toBe(1)
        ->and(DB::table('employee_route_points')->where('employee_id', $employee->id)->count())->toBe(1)
        ->and($before['total'])->toBe($after['total'])
        ->and($after['active'])->toBe($before['active'] - 1)
        ->and($after['inactive'])->toBe($before['inactive'] + 1);
});

it('deactivates an assigned center manager instead of deleting the assignment', function () {
    $org = seedOrg();
    $manager = $org['centerManager'];

    $component = Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->call('setTeamCenterOpen', $org['centerA']->id, true)
        ->assertSee("reviewTeamDeletion('manager', {$manager->id})", false)
        ->call('reviewTeamDeletion', 'manager', $manager->id)
        ->assertNotified(TeamMemberDeletionGuard::MANAGER_BLOCKED_MESSAGE)
        ->assertSee('Center Manager Assignments:')
        ->assertSee('Deactivate instead');

    expect($manager->fresh())->not->toBeNull()
        ->and($manager->managedCenters()->whereKey($org['centerA']->id)->exists())->toBeTrue();

    $component->call('deactivateBlockedMember')->assertNotified('Center manager deactivated.');

    expect($manager->fresh()->is_active)->toBeFalse()
        ->and($manager->managedCenters()->whereKey($org['centerA']->id)->exists())->toBeTrue()
        ->and($org['centerA']->fresh())->not->toBeNull();
});

it('permanently deletes a center manager account that has no related records', function () {
    $org = seedOrg();
    $manager = User::query()->create([
        'name' => 'Unassigned Manager',
        'email' => 'unassigned-manager@test.local',
        'login_id' => 'unassignedmgr',
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);

    expect(app(TeamMemberDeletionGuard::class)->blockersForUser($manager))->toBe([])
        ->and(app(TeamMemberDeletionGuard::class)->deleteUserIfUnused($manager))->toBeTrue()
        ->and(User::query()->find($manager->id))->toBeNull();
});

it('stops other roles and protects administrator accounts', function () {
    $org = seedOrg();
    $otherAdmin = User::query()->create([
        'name' => 'Other Admin',
        'email' => 'other-admin@test.local',
        'login_id' => 'otheradmin',
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Admin->value,
        'is_active' => true,
    ]);
    $coordinator = User::query()->create([
        'name' => 'Coord',
        'email' => 'coord-actions@test.local',
        'login_id' => 'coordactions',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->call('reviewTeamDeletion', 'employee', $org['empA']->id)
        ->assertForbidden();

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->call('reviewTeamDeletion', 'employee', $org['empA']->id)
        ->assertForbidden();

    Livewire::actingAs($org['centerManager'])
        ->test(ListEmployees::class)
        ->call('reviewTeamDeletion', 'employee', $org['empA']->id)
        ->assertForbidden()
        ->assertDontSee('reviewTeamDeletion');

    expect(app(TeamMemberDeletionGuard::class)->deleteUserIfUnused($org['admin']))->toBeFalse()
        ->and(app(TeamMemberDeletionGuard::class)->deleteUserIfUnused($otherAdmin))->toBeFalse()
        ->and($org['admin']->fresh())->not->toBeNull()
        ->and($otherAdmin->fresh())->not->toBeNull()
        ->and(EmployeeResource::canEdit($org['empB']))->toBeFalse();

    $this->actingAs($org['admin']);
    expect(EmployeeResource::canEdit($org['empB']))->toBeTrue()
        ->and(EmployeeResource::shouldRegisterNavigation())->toBeFalse();

    Livewire::withQueryParams([
        'open_center' => $org['centerB']->id,
        'teamSearch' => 'Emp B',
        'teamStatus' => 'active',
    ])->actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->assertSet('openCenterIds', [(int) $org['centerB']->id])
        ->assertSet('teamSearch', 'Emp B')
        ->assertSet('teamStatus', 'active')
        ->assertSee('Emp B');
});
