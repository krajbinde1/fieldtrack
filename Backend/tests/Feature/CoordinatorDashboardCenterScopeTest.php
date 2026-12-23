<?php

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function coordinatorScopeFixture(): array
{
    $org = seedOrg();

    $coordinator = User::query()->create([
        'name' => 'Scope Coordinator',
        'email' => 'scope-coordinator@test.local',
        'login_id' => 'scopecoordinator',
        'password' => Hash::make(str()->random(16)),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $coordinator->coordinatedCenters()->attach([$org['centerA']->id, $org['centerB']->id]);

    $outsideCenter = Center::query()->create([
        'scheme_id' => $org['projectB']->id,
        'name' => 'Unassigned Center',
        'code' => 'UC',
        'is_active' => true,
    ]);
    $outsideEmployee = Employee::query()->create([
        'center_id' => $outsideCenter->id,
        'full_name' => 'Unassigned Staff',
        'mobile' => '9123400001',
        'status' => true,
        'staff_role' => 'mobilizer',
    ]);
    $outsideEmployee->assignCenter($outsideCenter->id);
    $outsideAttendance = Attendance::query()->create([
        'employee_id' => $outsideEmployee->id,
        'attendance_date' => AttendanceCalendar::today()->toDateString(),
        'punch_in_time' => '09:00:00',
        'attendance_status' => 'Punched In',
        'approval_status' => 'Pending',
    ]);

    return $org + [
        'coordinator' => $coordinator,
        'outsideCenter' => $outsideCenter,
        'outsideEmployee' => $outsideEmployee,
        'outsideAttendance' => $outsideAttendance,
    ];
}

it('scopes the coordinator dashboard and center list to assigned centers only', function () {
    $f = coordinatorScopeFixture();
    Sanctum::actingAs($f['coordinator']);

    $dashboard = $this->getJson('/api/dashboard')->assertOk()->json('data');
    expect($dashboard['role'])->toBe(UserRole::CenterCoordinator->value)
        ->and($dashboard['centers'])->toBe(2)
        ->and($dashboard['active_centers'])->toBe(2);

    $centerIds = collect($this->getJson('/api/director/centers')->assertOk()->json('data'))
        ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    expect($centerIds)->toBe(collect([$f['centerA']->id, $f['centerB']->id])->sort()->values()->all());

    $employees = json_encode($this->getJson('/api/director/employees')->assertOk()->json());
    expect($employees)->not->toContain('Unassigned Staff');

    $wallets = json_encode($this->getJson('/api/wallets')->assertOk()->json());
    expect($wallets)->not->toContain('Unassigned Center');

    Sanctum::actingAs($f['director']);
    $director = $this->getJson('/api/dashboard')->assertOk()->json('data');
    expect($director['centers'])->toBe(2);
});

it('blocks coordinator access to an unassigned center through every dashboard drill-down', function () {
    $f = coordinatorScopeFixture();
    Sanctum::actingAs($f['coordinator']);
    $c = $f['outsideCenter']->id;

    foreach ([
        "/api/dashboard?center_id={$c}",
        "/api/director/centers/{$c}",
        "/api/director/centers/{$c}/financial-overview",
        "/api/director/centers/{$c}/financial-transactions",
        "/api/director/centers/{$c}/incomes",
        "/api/director/team-attendance/employees/{$f['outsideEmployee']->id}",
        "/api/director/team-attendance/{$f['outsideAttendance']->id}",
        "/api/director/route-tracking/{$f['outsideAttendance']->id}",
        "/api/wallets/{$c}",
        "/api/wallets/{$c}/transactions",
        "/api/wallets/{$c}/ledger",
    ] as $url) {
        $status = $this->getJson($url)->status();
        expect(in_array($status, [403, 404], true))->toBeTrue("{$url} returned {$status}");
    }

    foreach ([
        "/api/director/employees?center_id={$c}",
        "/api/director/team-attendance?center_id={$c}",
        "/api/director/route-tracking?center_id={$c}",
        "/api/director/admissions?center_id={$c}",
        "/api/director/field-activities?center_id={$c}",
        "/api/director/leaves?center_id={$c}",
        "/api/director/expenses?center_id={$c}",
    ] as $url) {
        $response = $this->getJson($url);
        if (in_array($response->status(), [403, 404], true)) {
            continue;
        }
        $response->assertOk();
        expect(json_encode($response->json()))->not->toContain('Unassigned Staff', "{$url} leaked unassigned data");
    }
});

it('keeps coordinator payroll data inside assigned centers', function () {
    $f = coordinatorScopeFixture();
    Sanctum::actingAs($f['coordinator']);
    $c = $f['outsideCenter']->id;
    $e = $f['outsideEmployee']->id;

    foreach ([
        "/api/payroll/employees/{$e}/salary",
        "/api/payroll/employees/{$e}/bank",
        "/api/payroll/holidays?center_id={$c}",
        "/api/payroll/ledger?employee_id={$e}",
    ] as $url) {
        $this->getJson($url)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'You cannot access payroll for this center.');
    }

    foreach ([
        "/api/payroll/dashboard?center_id={$c}",
        "/api/payroll/runs?center_id={$c}",
        "/api/payroll/attendance?center_id={$c}",
        "/api/payroll/corrections?center_id={$c}",
        '/api/payroll/dashboard',
        '/api/payroll/runs',
    ] as $url) {
        $response = $this->getJson($url);
        if (in_array($response->status(), [403, 404, 422], true)) {
            continue;
        }
        $response->assertOk();
        $body = json_encode($response->json());
        expect($body)->not->toContain('Unassigned Staff', "{$url} leaked unassigned staff")
            ->and($body)->not->toContain('Unassigned Center', "{$url} leaked unassigned center");
    }
});

it('does not give the coordinator director or admin actions', function () {
    $f = coordinatorScopeFixture();
    Sanctum::actingAs($f['coordinator']);

    $this->postJson('/api/wallets/reversals', [])->assertForbidden();
    $this->postJson('/api/wallets/adjustments', [])->assertForbidden();
    $this->postJson('/api/wallets/fund-transfers', [])->assertForbidden();

    foreach ([
        '/api/wallets/reversals/1/authorize',
        '/api/wallets/adjustments/1/authorize',
        '/api/director/expenses/1/pay',
    ] as $url) {
        $status = $this->postJson($url)->status();
        expect(in_array($status, [403, 404], true))->toBeTrue("{$url} returned {$status}");
    }
});
