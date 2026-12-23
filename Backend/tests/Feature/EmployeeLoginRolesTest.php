<?php

use App\Enums\AdmissionStatus;
use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\Admission;
use App\Models\Employee;
use App\Models\EmployeeRoutePoint;
use App\Models\User;
use App\Services\CenterStaffCredentialService;
use Filament\Forms\Components\Select;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/**
 * @return array<string, string>
 */
function additionalEmployeeRoles(): array
{
    return [
        CenterStaffRole::Housekeeper->value => '9810000001',
        CenterStaffRole::QTeam->value => '9810000002',
        CenterStaffRole::Counsellor->value => '9810000003',
        CenterStaffRole::Receptionist->value => '9810000004',
        CenterStaffRole::Mis->value => '9810000005',
        CenterStaffRole::PlacementOfficer->value => '9810000006',
        CenterStaffRole::Warden->value => '9810000007',
        CenterStaffRole::Watchman->value => '9810000008',
    ];
}

function employeeRoleCoordinator(): User
{
    return User::query()->create([
        'name' => 'Role Coordinator',
        'email' => 'role-coordinator@test.local',
        'login_id' => '9123456902',
        'password' => Hash::make('1234'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
        'is_center_login' => false,
        'must_change_password' => false,
    ]);
}

it('offers all twelve login roles to a coordinator and the eleven staff roles to a center manager and admin', function () {
    $org = seedOrg();
    $coordinator = employeeRoleCoordinator();
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    Livewire::actingAs($coordinator)
        ->test(CreateEmployee::class)
        ->assertFormFieldExists('staff_role', function (Select $field): bool {
            expect($field->getOptions())->toBe([UserRole::CenterManager->value => 'Center Manager'] + CenterStaffRole::options())
                ->and($field->getOptions())->toHaveCount(12)
                ->and(array_values($field->getOptions()))->toBe([
                    'Center Manager',
                    'Trainer',
                    'Mobilizer',
                    'Food & Hostel Supervisor',
                    'Housekeeper',
                    'Q Team',
                    'Counsellor',
                    'Receptionist',
                    'MIS',
                    'Placement Officer',
                    'Warden',
                    'Watchman',
                ]);

            return true;
        });

    Livewire::actingAs($org['centerManager'])
        ->test(CreateEmployee::class)
        ->assertFormFieldExists('staff_role', function (Select $field): bool {
            expect($field->getOptions())->toBe(CenterStaffRole::options())
                ->and(array_key_exists(UserRole::CenterManager->value, $field->getOptions()))->toBeFalse();

            return true;
        });

    Livewire::actingAs($org['admin'])
        ->test(EditEmployee::class, ['record' => $org['empB']->id])
        ->assertFormFieldExists('staff_role', function (Select $field): bool {
            expect($field->getOptions())->toBe(CenterStaffRole::options());

            return true;
        });
});

it('lets a coordinator create each additional role only inside an assigned center', function () {
    $org = seedOrg();
    $coordinator = employeeRoleCoordinator();
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $outsider = User::query()->create([
        'name' => 'Outside Coordinator',
        'email' => 'outside-coordinator@test.local',
        'login_id' => '9123456903',
        'password' => Hash::make('1234'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
        'is_center_login' => false,
        'must_change_password' => false,
    ]);

    foreach (additionalEmployeeRoles() as $role => $mobile) {
        Livewire::actingAs($coordinator)
            ->test(CreateEmployee::class)
            ->set('data.full_name', CenterStaffRole::from($role)->label().' Member')
            ->set('data.mobile', $mobile)
            ->set('data.center_id', $org['centerA']->id)
            ->set('data.staff_role', $role)
            ->set('data.salary_type', 'non_salaried')
            ->set('data.status', true)
            ->call('create')
            ->assertHasNoFormErrors();

        $employee = Employee::query()->where('mobile', $mobile)->first();
        $account = $employee?->user;

        expect($employee)->not->toBeNull()
            ->and($employee->center_id)->toBe($org['centerA']->id)
            ->and($employee->staff_role)->toBe($role)
            ->and($employee->designation)->toBe(CenterStaffRole::from($role)->label())
            ->and($account)->not->toBeNull()
            ->and($account->role)->toBe(UserRole::Employee->value)
            ->and($account->login_id)->toBe($mobile)
            ->and($account->must_change_password)->toBeTrue()
            ->and(Hash::check(substr($mobile, -4), $account->password))->toBeTrue();
    }

    $this->actingAs($outsider)
        ->get(EmployeeResource::getUrl('create'))
        ->assertForbidden();

    expect(Employee::query()->where('mobile', '9810000099')->exists())->toBeFalse();
});

it('lets a center manager create a new employee role in their center and rejects another center', function () {
    $org = seedOrg();

    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/employees', [
            'center_id' => $org['centerB']->id,
            'full_name' => 'Other Center Warden',
            'mobile' => '9810000019',
            'staff_role' => CenterStaffRole::Warden->value,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['center_id']);

    expect(Employee::query()->where('mobile', '9810000019')->exists())->toBeFalse();

    $this->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/employees', [
            'center_id' => $org['centerA']->id,
            'full_name' => 'Center A Warden',
            'mobile' => '9810000018',
            'staff_role' => CenterStaffRole::Warden->value,
        ])
        ->assertCreated()
        ->assertJsonPath('data.staff_role', CenterStaffRole::Warden->value)
        ->assertJsonPath('data.staff_role_label', 'Warden');

    $account = User::query()->where('login_id', '9810000018')->first();
    expect($account?->role)->toBe(UserRole::Employee->value)
        ->and(Hash::check('0018', $account->password))->toBeTrue();
});

it('lets admin assign every additional role from any center', function () {
    $org = seedOrg();
    $employee = $org['empB'];

    foreach (additionalEmployeeRoles() as $role => $mobile) {
        Livewire::actingAs($org['admin'])
            ->test(EditEmployee::class, ['record' => $employee->id])
            ->set('data.login_id', '9000000002')
        ->set('data.staff_role', $role)
            ->call('save')
            ->assertHasNoFormErrors();

        expect($employee->fresh()->staff_role)->toBe($role)
            ->and($employee->fresh()->center_id)->toBe($org['centerB']->id);
    }
});

it('logs in, punches, and records a route for every additional employee role', function () {
    Storage::fake('public');
    $org = seedOrg();
    $credentials = app(CenterStaffCredentialService::class);
    $blocked = [
        'center_manager_dashboard',
        'admission_review_center',
        'expense_approve_assigned',
        'admission_target_manage_center',
    ];

    foreach (additionalEmployeeRoles() as $role => $mobile) {
        $staff = CenterStaffRole::from($role);
        $employee = $credentials->placeEmployee([
            'center_id' => $org['centerA']->id,
            'full_name' => $staff->label().' Field',
            'mobile' => $mobile,
            'staff_role' => $role,
            'designation' => $staff->label(),
            'department' => 'Center',
            'status' => true,
        ]);
        $account = $employee->user;

        $login = $this->postJson('/api/login', [
            'login_id' => $mobile,
            'password' => substr($mobile, -4),
            'device_id' => 'role-device-'.$role,
        ])->assertOk();

        $permissions = $login->json('permissions');
        $login->assertJsonPath('user.role', UserRole::Employee->value)
            ->assertJsonPath('user.must_change_password', true)
            ->assertJsonPath('employee.staff_role', $role)
            ->assertJsonPath('employee.staff_role_label', $staff->label());

        expect($permissions)->toContain('attendance')
            ->and($permissions)->toContain('route_tracking')
            ->and(array_values(array_intersect($blocked, $permissions)))->toBe([])
            ->and($staff->reservedPermissions())->toBe([]);

        if ($staff->canSubmitAdmissions()) {
            expect($permissions)->toContain('admissions', 'admission_targets');
        } else {
            expect($permissions)->not->toContain('admissions')
                ->and($permissions)->not->toContain('admission_targets');
        }

        $punchIn = $this->actingAs($account, 'sanctum')
            ->post('/api/attendance/punch-in', [
                'latitude' => 18.52,
                'longitude' => 73.85,
                'location_address' => 'Center A',
                'photo' => UploadedFile::fake()->image($role.'-in.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $attendanceId = $punchIn->json('data.id');

        $this->actingAs($account, 'sanctum')
            ->postJson('/api/employee/route-points/batch', [
                'attendance_id' => $attendanceId,
                'points' => [[
                    'local_uuid' => (string) Str::uuid(),
                    'latitude' => 18.521,
                    'longitude' => 73.851,
                    'recorded_at' => now()->toIso8601String(),
                    'source' => 'gps',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('inserted', 1);

        $this->actingAs($account, 'sanctum')
            ->post('/api/attendance/punch-out', [
                'latitude' => 18.53,
                'longitude' => 73.86,
                'location_address' => 'Center A Out',
                'photo' => UploadedFile::fake()->image($role.'-out.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $attendance = $employee->fresh()->attendances()->first();
        expect($attendance)->not->toBeNull()
            ->and($attendance->punch_in_time)->not->toBeNull()
            ->and($attendance->punch_out_time)->not->toBeNull()
            ->and(EmployeeRoutePoint::query()->where('employee_id', $employee->id)->exists())->toBeTrue();
    }
});

it('keeps admission submission off the new field roles and on the reused housekeeper and mis roles', function () {
    $org = seedOrg();
    $credentials = app(CenterStaffCredentialService::class);

    foreach (additionalEmployeeRoles() as $role => $mobile) {
        $staff = CenterStaffRole::from($role);
        $employee = $credentials->placeEmployee([
            'center_id' => $org['centerA']->id,
            'full_name' => $staff->label().' Admission',
            'mobile' => $mobile,
            'staff_role' => $role,
            'designation' => $staff->label(),
            'department' => 'Center',
            'status' => true,
        ]);

        $admission = Admission::create([
            'scheme_id' => $org['projectA']->id,
            'center_id' => $org['centerA']->id,
            'employee_id' => $employee->id,
            'created_by_user_id' => $employee->user->id,
            'status' => AdmissionStatus::Draft,
            'current_step' => 1,
        ]);

        $response = $this->actingAs($employee->user, 'sanctum')
            ->postJson('/api/admissions/'.$admission->id.'/submit');

        if ($staff->canSubmitAdmissions()) {
            expect($staff)->toBeIn([CenterStaffRole::Housekeeper, CenterStaffRole::Mis])
                ->and($response->json('message'))->not->toContain('cannot submit admissions');
        } else {
            $response->assertStatus(422)
                ->assertJsonFragment(['message' => $staff->label().' cannot submit admissions.']);
            expect($admission->fresh()->status)->toBe(AdmissionStatus::Draft);
        }
    }
});

it('shows the additional roles in team management, hierarchy, and the director role filter', function () {
    $org = seedOrg();
    $coordinator = employeeRoleCoordinator();
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $credentials = app(CenterStaffCredentialService::class);

    foreach (additionalEmployeeRoles() as $role => $mobile) {
        $staff = CenterStaffRole::from($role);
        $credentials->placeEmployee([
            'center_id' => $org['centerA']->id,
            'full_name' => $staff->label().' Listed',
            'mobile' => $mobile,
            'staff_role' => $role,
            'designation' => $staff->label(),
            'department' => 'Center',
            'status' => true,
        ]);
    }

    $list = Livewire::actingAs($coordinator)->test(ListEmployees::class);
    expect(array_keys($list->instance()->teamRoleOptions()))->toBe(array_keys(
        [
            UserRole::CenterManager->value => UserRole::CenterManager->label(),
            UserRole::ProjectHead->value => UserRole::ProjectHead->label(),
        ] + CenterStaffRole::options(),
    ));

    $list->set('teamRole', CenterStaffRole::QTeam->value)
        ->assertSee('Q Team Listed')
        ->assertDontSee('Watchman Listed');

    $hierarchy = Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->set('teamLayout', 'hierarchy');
    $roles = collect($hierarchy->instance()->hierarchyTree())
        ->flatMap(fn (array $center): array => $center['employees'])
        ->pluck('role_key');

    expect($roles->all())->toContain(
        CenterStaffRole::Housekeeper->value,
        CenterStaffRole::QTeam->value,
        CenterStaffRole::Counsellor->value,
        CenterStaffRole::Receptionist->value,
        CenterStaffRole::Mis->value,
        CenterStaffRole::PlacementOfficer->value,
        CenterStaffRole::Warden->value,
        CenterStaffRole::Watchman->value,
    );
    $hierarchy->assertSee('Q Team Listed')
        ->assertSee('Watchman');

    $meta = collect(
        $this->actingAs($org['director'], 'sanctum')
            ->getJson('/api/director/employees')
            ->assertOk()
            ->json('meta.roles'),
    );
    expect($meta->pluck('label')->all())->toContain(
        'Housekeeper',
        'Q Team',
        'Counsellor',
        'Receptionist',
        'MIS',
        'Placement Officer',
        'Warden',
        'Watchman',
    );

    $filtered = collect(
        $this->actingAs($org['director'], 'sanctum')
            ->getJson('/api/director/employees?role=q_team')
            ->assertOk()
            ->json('data'),
    )->pluck('full_name');

    expect($filtered->all())->toContain('Q Team Listed')
        ->and($filtered->all())->not->toContain('Watchman Listed');
});
