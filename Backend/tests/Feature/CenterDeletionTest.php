<?php

use App\Filament\Resources\Centers\CenterResource;
use App\Filament\Resources\Centers\Pages\ListCenters;
use App\Filament\Widgets\DirectorAdminStatsWidget;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\Center;
use App\Models\Employee;
use App\Models\EmployeeRoutePoint;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\Scheme;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\CenterDeletionGuard;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;

function spareCenter(array $org, string $name = 'Spare Center'): Center
{
    return Center::query()->create([
        'scheme_id' => $org['projectA']->id,
        'name' => $name,
        'is_active' => true,
    ]);
}

it('shows delete to an admin and checks relationships only after delete is clicked', function () {
    $org = seedOrg();
    $spare = spareCenter($org);

    $page = Livewire::actingAs($org['admin'])
        ->test(ListCenters::class)
        ->assertActionVisible(TestAction::make('openDashboard')->table($org['centerA']))
        ->assertActionVisible(TestAction::make('edit')->table($org['centerA']))
        ->assertActionVisible(TestAction::make('delete')->table($org['centerA']))
        ->assertActionVisible(TestAction::make('delete')->table($spare))
        ->callAction(TestAction::make('delete')->table($org['centerA']));

    $notice = collect(session('filament.claimed_notifications', []))
        ->first(fn (array $notification): bool => ($notification['title'] ?? null) === CenterDeletionGuard::BLOCKED_MESSAGE);

    expect($notice['body'] ?? '')->toContain('Employees: 1')
        ->and($notice['body'])->toContain('Center Manager Assignments: 1');

    $page->assertNotified(CenterDeletionGuard::BLOCKED_MESSAGE);

    Livewire::actingAs($org['admin'])
        ->test(ListCenters::class)
        ->callAction(TestAction::make('delete')->table($spare))
        ->assertMountedActionModalSee([
            'Delete Center',
            $spare->name,
            'Are you sure you want to permanently delete this center? This action cannot be undone.',
            'Cancel',
            'Delete Center',
        ]);

    expect(Center::query()->find($org['centerA']->id))->not->toBeNull()
        ->and(Center::query()->find($spare->id))->not->toBeNull()
        ->and(app(CenterDeletionGuard::class)->blockers($spare))->toBe([]);
});

it('permanently deletes an empty center and refreshes the dashboard count', function () {
    $org = seedOrg();
    $spare = spareCenter($org);
    $spare->forceFill(['login_user_id' => $org['admin']->id])->save();
    $users = User::query()->count();
    $schemes = Scheme::query()->count();
    $employees = Employee::withTrashed()->count();

    $before = collect(
        Livewire::actingAs($org['admin'])->test(DirectorAdminStatsWidget::class)->instance()->getCards(),
    )->firstWhere('label', 'Total Centers')['value'];

    $this->withSession([AdminCenterContext::SESSION_KEY => $spare->id]);

    Livewire::actingAs($org['admin'])
        ->test(ListCenters::class)
        ->searchTable('Spare')
        ->filterTable('scheme_id', $org['projectA']->id)
        ->set('tableRecordsPerPage', 5)
        ->callAction(TestAction::make('delete')->table($spare))
        ->callMountedAction()
        ->assertNotified('Center deleted successfully.')
        ->assertSet('tableSearch', 'Spare')
        ->assertSet('tableFilters.scheme_id.value', $org['projectA']->id)
        ->assertSet('tableRecordsPerPage', 5)
        ->assertDontSee($spare->name);

    expect(Center::query()->find($spare->id))->toBeNull()
        ->and(session(AdminCenterContext::SESSION_KEY))->toBeNull()
        ->and(User::query()->count())->toBe($users)
        ->and(User::query()->find($org['admin']->id))->not->toBeNull()
        ->and(Scheme::query()->count())->toBe($schemes)
        ->and(Employee::withTrashed()->count())->toBe($employees)
        ->and(Center::query()->find($org['centerA']->id))->not->toBeNull()
        ->and(Center::query()->find($org['centerB']->id))->not->toBeNull();

    $after = collect(
        Livewire::actingAs($org['admin'])->test(DirectorAdminStatsWidget::class)->instance()->getCards(),
    )->firstWhere('label', 'Total Centers')['value'];

    expect((int) $after)->toBe((int) $before - 1);
});

it('blocks deletion when employees, managers, coordinators, or historical records exist', function () {
    $org = seedOrg();
    $guard = app(CenterDeletionGuard::class);

    $inactiveCenter = spareCenter($org, 'Inactive Center');
    Employee::query()->create([
        'center_id' => $inactiveCenter->id,
        'full_name' => 'Inactive Member',
        'mobile' => '9811000001',
        'status' => false,
    ]);

    $managerCenter = spareCenter($org, 'Manager Center');
    $org['centerManager']->managedCenters()->attach($managerCenter->id);

    $coordinator = User::query()->create([
        'name' => 'Delete Coord',
        'email' => 'delete-coord@test.local',
        'login_id' => '9123456991',
        'password' => Hash::make('1234'),
        'role' => 'center_coordinator',
        'is_active' => true,
        'is_center_login' => false,
    ]);
    $coordinatorCenter = spareCenter($org, 'Coordinator Center');
    $coordinator->coordinatedCenters()->attach($coordinatorCenter->id);

    $historyCenter = spareCenter($org, 'History Center');
    $admission = Admission::query()->create([
        'scheme_id' => $org['projectA']->id,
        'center_id' => $historyCenter->id,
        'employee_id' => $org['empA']->id,
        'created_by_user_id' => $org['userA']->id,
        'status' => 'draft',
        'current_step' => 1,
    ]);
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $historyCenter->id,
        'scheme_id' => $org['projectA']->id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'EXP-HISTORY-1',
        'status' => 'draft',
        'payment_status' => 'unpaid',
        'current_level' => 0,
        'total_amount' => 25,
    ]);
    $approval = ExpenseApproval::query()->create([
        'expense_claim_id' => $claim->id,
        'level' => 1,
        'action' => 'approved',
        'user_id' => $org['admin']->id,
        'approver_name' => 'Admin',
        'role' => 'admin',
    ]);

    $attendanceCenter = spareCenter($org, 'Attendance Center');
    $former = Employee::query()->create([
        'center_id' => $attendanceCenter->id,
        'full_name' => 'Former Member',
        'mobile' => '9811000002',
        'status' => false,
    ]);
    $attendance = Attendance::query()->create([
        'employee_id' => $former->id,
        'attendance_date' => now()->toDateString(),
        'punch_in_time' => '09:00:00',
        'attendance_status' => 'Punched In',
        'approval_status' => 'Pending',
    ]);
    $route = EmployeeRoutePoint::query()->create([
        'attendance_id' => $attendance->id,
        'employee_id' => $former->id,
        'local_uuid' => (string) Str::uuid(),
        'latitude' => 18.52,
        'longitude' => 73.85,
        'recorded_at' => now(),
        'source' => 'gps',
    ]);
    $former->delete();

    $list = Livewire::actingAs($org['admin'])->test(ListCenters::class);
    $this->actingAs($org['admin']);

    foreach ([$org['centerA'], $inactiveCenter, $managerCenter, $coordinatorCenter, $historyCenter, $attendanceCenter] as $blocked) {
        $list->assertActionVisible(TestAction::make('delete')->table($blocked))
            ->callAction(TestAction::make('delete')->table($blocked))
            ->assertNotified(CenterDeletionGuard::BLOCKED_MESSAGE);
        expect($guard->deleteIfUnused($blocked->fresh()))->toBeFalse()
            ->and(Center::query()->find($blocked->id))->not->toBeNull();
    }

    expect($inactiveCenter->employees()->count())->toBe(1)
        ->and($historyCenter->employees()->count())->toBe(0)
        ->and($attendanceCenter->employees()->count())->toBe(0)
        ->and($guard->blockers($historyCenter->fresh()))->toHaveKeys(['Admissions', 'Expenses'])
        ->and($guard->blockers($attendanceCenter->fresh()))->toHaveKeys(['Employees', 'Attendance Records', 'Route Tracking'])
        ->and($guard->blockers($managerCenter->fresh()))->toHaveKey('Center Manager Assignments')
        ->and($guard->blockers($coordinatorCenter->fresh()))->toHaveKey('Center Coordinator Assignments')
        ->and(Employee::withTrashed()->find($former->id))->not->toBeNull()
        ->and(Attendance::withTrashed()->find($attendance->id))->not->toBeNull()
        ->and(EmployeeRoutePoint::query()->find($route->id))->not->toBeNull()
        ->and(Admission::query()->find($admission->id))->not->toBeNull()
        ->and(ExpenseClaim::query()->find($claim->id))->not->toBeNull()
        ->and(ExpenseApproval::query()->find($approval->id))->not->toBeNull()
        ->and($org['centerManager']->fresh()->managedCenters()->pluck('centers.id')->all())->toContain($managerCenter->id)
        ->and($coordinator->fresh()->coordinatedCenters()->pluck('centers.id')->all())->toBe([$coordinatorCenter->id])
        ->and(DB::table('employees')->where('center_id', $inactiveCenter->id)->count())->toBe(1);
});

it('refuses a delete that becomes blocked after the list was loaded', function () {
    $org = seedOrg();
    $spare = spareCenter($org);
    $coordinator = User::query()->create([
        'name' => 'Late Coord',
        'email' => 'late-coord@test.local',
        'login_id' => '9123456992',
        'password' => Hash::make('1234'),
        'role' => 'center_coordinator',
        'is_active' => true,
        'is_center_login' => false,
    ]);

    $page = Livewire::actingAs($org['admin'])
        ->test(ListCenters::class)
        ->assertActionVisible(TestAction::make('delete')->table($spare))
        ->callAction(TestAction::make('delete')->table($spare));

    $coordinator->coordinatedCenters()->attach($spare->id);

    $page->call('callMountedAction')
        ->assertNotified(CenterDeletionGuard::BLOCKED_MESSAGE);

    expect(Center::query()->find($spare->id))->not->toBeNull()
        ->and($spare->fresh()->coordinators()->pluck('users.id')->all())->toBe([$coordinator->id])
        ->and(User::query()->find($coordinator->id))->not->toBeNull();
});

it('does not let a director, coordinator, or center manager delete a center', function () {
    $org = seedOrg();
    $spare = spareCenter($org);
    $coordinator = User::query()->create([
        'name' => 'View Coord',
        'email' => 'view-coord@test.local',
        'login_id' => '9123456993',
        'password' => Hash::make('1234'),
        'role' => 'center_coordinator',
        'is_active' => true,
        'is_center_login' => false,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $org['director']->directedCenters()->syncWithoutDetaching([$spare->id]);

    foreach ([$org['director'], $coordinator, $org['centerManager']] as $actor) {
        $this->actingAs($actor);

        expect(CenterResource::canDelete($spare))->toBeFalse()
            ->and(CenterResource::canDelete($org['centerA']))->toBeFalse()
            ->and(app(CenterDeletionGuard::class)->deleteIfUnused($spare->fresh()))->toBeFalse();

        Livewire::actingAs($actor)
            ->test(ListCenters::class)
            ->assertActionVisible(TestAction::make('openDashboard')->table($org['centerA']))
            ->assertActionHidden(TestAction::make('delete')->table($org['centerA']))
            ->mountAction(TestAction::make('delete')->table($org['centerA']))
            ->call('callMountedAction');
    }

    expect(Center::query()->find($spare->id))->not->toBeNull()
        ->and(Center::query()->find($org['centerA']->id))->not->toBeNull()
        ->and($org['centerA']->fresh()->centerManagers()->count())->toBeGreaterThan(0);
});

it('does not run center deletion checks while loading the centers list', function () {
    $org = seedOrg();

    foreach (range(1, 8) as $index) {
        spareCenter($org, 'Bulk Center '.$index);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::actingAs($org['admin'])
        ->test(ListCenters::class)
        ->assertOk()
        ->assertActionVisible(TestAction::make('openDashboard')->table($org['centerA']))
        ->assertActionVisible(TestAction::make('delete')->table($org['centerA']))
        ->assertActionHidden(TestAction::make('confirmCenterDeletion')->table($org['centerA']));

    $queries = collect(DB::getQueryLog())->pluck('query');
    $guardQueries = $queries->filter(function (string $sql): bool {
        if (str_contains($sql, 'sqlite_master') || str_contains($sql, 'information_schema')) {
            return true;
        }

        foreach ([
            'attendances',
            'employee_route_points',
            'attendance_presence',
            'employee_presence_events',
            'admissions',
            'expense_claims',
            'admission_targets',
            'leave_requests',
            'field_activities',
            'center_director_assignments',
            'project_head_center_assignments',
            'employee_center_assignments',
        ] as $table) {
            if (str_contains($sql, 'from "'.$table.'"')) {
                return true;
            }
        }

        foreach (['center_coordinator_assignments', 'center_manager_assignments'] as $table) {
            if (str_contains($sql, 'from "'.$table.'"') && ! str_contains($sql, 'from "users"')) {
                return true;
            }
        }

        return str_contains($sql, 'from "employees"')
            && ! str_contains($sql, 'employees_count')
            && ! str_contains($sql, 'deleted_at');
    });

    expect($guardQueries->all())->toBe([])
        ->and($queries->count())->toBeLessThan(20);
});
