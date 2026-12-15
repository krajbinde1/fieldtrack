<?php

use App\Enums\UserRole;
use App\Filament\Widgets\DirectorAdminStatsWidget;
use App\Filament\Widgets\DirectorTodayTeamActivityWidget;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

it('shows center manager punch details and counts for director and coordinator without changing admin', function () {
    $org = seedOrg();
    $today = AttendanceCalendar::today()->toDateString();

    $managerEmployee = Employee::query()->create([
        'center_id' => $org['centerA']->id,
        'full_name' => 'Center Manager Patil',
        'mobile' => '9777777701',
        'status' => true,
        'designation' => 'Center Manager',
    ]);
    $org['centerManager']->update(['employee_id' => $managerEmployee->id]);

    Attendance::query()->create([
        'employee_id' => $managerEmployee->id,
        'attendance_date' => $today,
        'punch_in_time' => '08:30:00',
        'punch_out_time' => '17:45:00',
        'attendance_status' => 'Present',
        'approval_status' => 'Pending',
    ]);

    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-cm-attendance@test.local',
        'login_id' => 'coordcmattendance',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $coordinator->coordinatedCenters()->attach([$org['centerA']->id, $org['centerB']->id]);

    session()->put(AdminCenterContext::SESSION_KEY, $org['centerA']->id);
    test()->withSession([AdminCenterContext::SESSION_KEY => $org['centerA']->id]);

    foreach ([$org['admin'], $org['director'], $coordinator] as $viewer) {
        Livewire::actingAs($viewer)
            ->test(DirectorTodayTeamActivityWidget::class)
            ->assertSee('Center Manager Patil')
            ->assertSee('08:30 AM')
            ->assertSee('05:45 PM');
    }

    $cardValue = function (User $viewer, string $label): string {
        $cards = Livewire::actingAs($viewer)
            ->test(DirectorAdminStatsWidget::class)
            ->instance()
            ->getCards();

        return (string) collect($cards)->firstWhere('label', $label)['value'];
    };

    expect($cardValue($org['admin'], 'Total Employees'))->toBe('1')
        ->and($cardValue($org['admin'], 'Punched In Today'))->toBe('0 / 1')
        ->and($cardValue($org['director'], 'Total Employees'))->toBe('2')
        ->and($cardValue($org['director'], 'Punched In Today'))->toBe('1 / 2')
        ->and($cardValue($coordinator, 'Total Employees'))->toBe('2')
        ->and($cardValue($coordinator, 'Punched In Today'))->toBe('1 / 2');

    foreach ([$org['admin'], $org['director'], $coordinator] as $viewer) {
        Sanctum::actingAs($viewer);
        $dashboard = test()->getJson('/api/dashboard?center_id='.$org['centerA']->id)->assertOk()->json('data');

        expect($dashboard['employees'])->toBe(2)
            ->and($dashboard['punched_in_today'])->toBe(1)
            ->and($dashboard['punched_out_today'])->toBe(1);
    }

    Sanctum::actingAs($org['director']);
    $directorRows = collect(test()->getJson('/api/director/team-attendance?center_id='.$org['centerA']->id)->assertOk()->json('data'));
    $directorManager = $directorRows->firstWhere('employee_id', $managerEmployee->id);
    expect($directorManager)->not->toBeNull()
        ->and($directorManager['punch_in_time'])->not->toBeNull()
        ->and($directorManager['punch_out_time'])->not->toBeNull();

    $directorRoute = collect(test()->getJson('/api/director/route-tracking?center_id='.$org['centerA']->id)->assertOk()->json('data'));
    expect($directorRoute->pluck('employee_id')->all())->toContain($managerEmployee->id);

    test()->getJson('/api/director/route-tracking/'.$directorManager['id'])->assertOk();

    Sanctum::actingAs($coordinator);
    $coordinatorRows = collect(test()->getJson('/api/director/team-attendance?center_id='.$org['centerA']->id)->assertOk()->json('data'));
    $coordinatorManager = $coordinatorRows->firstWhere('employee_id', $managerEmployee->id);
    expect($coordinatorManager['punch_in_time'])->not->toBeNull()
        ->and($coordinatorManager['punch_out_time'])->not->toBeNull();
    test()->getJson('/api/director/route-tracking/'.$coordinatorManager['id'])->assertOk();

    Sanctum::actingAs($org['admin']);
    $adminRoute = collect(test()->getJson('/api/director/route-tracking?center_id='.$org['centerA']->id)->assertOk()->json('data'));
    expect($adminRoute->pluck('employee_id')->all())->not->toContain($managerEmployee->id);

    Sanctum::actingAs($org['centerManager']->fresh());
    $own = test()->getJson('/api/dashboard')->assertOk()->json('data');
    expect($own['employees'])->toBe(1)
        ->and($own['punched_in_today'])->toBe(0);
});
