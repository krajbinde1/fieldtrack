<?php

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\PayrollRun;
use App\Models\SalaryAdvanceRequest;
use App\Models\User;
use App\Services\Payroll\PayrollException;
use App\Services\Payroll\PayrollService;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function centerApprovalFixture(bool $withCoordinator = true): array
{
    $org = seedOrg();
    $coordinator = User::create([
        'name' => 'Coordinator Approver',
        'email' => 'coord-approver@test.local',
        'login_id' => 'coordapprover',
        'password' => Hash::make('Coord@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    if ($withCoordinator) {
        $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    }
    $idlePm = User::create([
        'name' => 'Unassigned PM',
        'email' => 'idle-pm@test.local',
        'login_id' => 'idlepm',
        'password' => Hash::make('ProjectHead@123'),
        'role' => UserRole::ProjectHead->value,
        'is_active' => true,
    ]);

    return $org + ['coordinator' => $coordinator, 'idlePm' => $idlePm, 'service' => app(PayrollService::class)];
}

function submitAbsentCorrection(array $f): AttendanceCorrectionRequest
{
    return $f['service']->submitCorrection($f['centerManager'], [
        'employee_id' => $f['empA']->id,
        'attendance_date' => '2026-03-04',
        'requested_status' => 'Absent',
        'reason' => 'Employee was on field duty without punch',
    ]);
}

function calculatedMarchRun(array $f): PayrollRun
{
    $service = $f['service'];
    $f['empA']->update(['joining_date' => '2026-01-01', 'status' => true]);
    $service->saveSettings($f['admin'], [
        'center_id' => $f['centerA']->id,
        'structure_method' => 'simple',
        'weekly_off_days' => [0],
        'effective_from' => '2026-03-01',
        'employer_name' => 'Workflow Employer',
    ]);
    $service->saveSalary($f['director'], $f['empA'], [
        'center_id' => $f['centerA']->id,
        'monthly_gross' => '31000',
        'effective_from' => '2026-03-01',
        'revision_reason' => 'Initial salary',
    ]);

    return $service->generate($f['centerManager'], $f['centerA']->id, 2026, 3);
}

it('lets either the project manager or the coordinator approve a correction once, then the director', function () {
    $f = centerApprovalFixture();
    $attendance = Attendance::query()->create([
        'employee_id' => $f['empA']->id,
        'attendance_date' => '2026-03-04',
        'punch_in_time' => '09:00:00',
        'attendance_status' => 'Present',
        'approval_status' => 'Approved',
    ]);
    $storedStatus = $attendance->fresh()->attendance_status;
    $correction = submitAbsentCorrection($f);
    expect($correction->status)->toBe('pending_coordinator');
    expect(AppNotification::query()->where('user_id', $f['projectHead']->id)->where('type', 'attendance_correction_submitted')->count())->toBe(1)
        ->and(AppNotification::query()->where('user_id', $f['coordinator']->id)->where('type', 'attendance_correction_submitted')->count())->toBe(1);

    expect(fn () => $f['service']->decideCorrection($f['centerManager'], $correction, 'approve'))->toThrow(PayrollException::class);
    expect(fn () => $f['service']->decideCorrection($f['director'], $correction, 'approve'))->toThrow(PayrollException::class);
    expect(fn () => $f['service']->decideCorrection($f['idlePm'], $correction, 'approve'))->toThrow(PayrollException::class);

    $f['service']->decideCorrection($f['projectHead'], $correction, 'approve');
    expect($correction->fresh()->status)->toBe('pending_director');
    expect(fn () => $f['service']->decideCorrection($f['coordinator'], $correction->fresh(), 'approve'))
        ->toThrow(PayrollException::class, 'not waiting');

    $f['service']->decideCorrection($f['director'], $correction->fresh(), 'approve');
    expect($correction->fresh()->status)->toBe('approved')
        ->and($attendance->fresh()->attendance_status)->toBe($storedStatus);

    Sanctum::actingAs($f['centerManager']);
    $tracked = collect($this->getJson('/api/payroll/tracking?type=correction')->assertOk()->json('data'))->firstWhere('id', $correction->id);
    $actors = collect($tracked['timeline'])->pluck('actor_role')->all();
    expect($tracked['status_label'])->toBe('Approved')
        ->and($actors)->toBe(['Center Manager', 'Project Manager', 'Director']);
});

it('stops a correction at rejection with a mandatory reason and never changes attendance', function () {
    $f = centerApprovalFixture();
    $attendance = Attendance::query()->create([
        'employee_id' => $f['empA']->id,
        'attendance_date' => '2026-03-04',
        'punch_in_time' => '09:00:00',
        'attendance_status' => 'Present',
        'approval_status' => 'Approved',
    ]);
    $storedStatus = $attendance->fresh()->attendance_status;
    $correction = submitAbsentCorrection($f);

    expect(fn () => $f['service']->decideCorrection($f['coordinator'], $correction, 'reject', ''))->toThrow(PayrollException::class);
    $f['service']->decideCorrection($f['coordinator'], $correction, 'reject', 'No field visit record');
    expect($correction->fresh()->status)->toBe('rejected_coordinator')
        ->and($attendance->fresh()->attendance_status)->toBe($storedStatus);
    expect(fn () => $f['service']->decideCorrection($f['director'], $correction->fresh(), 'approve'))->toThrow(PayrollException::class);

    Sanctum::actingAs($f['centerManager']);
    $tracked = collect($this->getJson('/api/payroll/tracking?type=correction')->assertOk()->json('data'))->firstWhere('id', $correction->id);
    $rejection = collect($tracked['timeline'])->firstWhere('outcome', 'rejected');
    expect($rejection['actor_name'])->toBe('Coordinator Approver')
        ->and($rejection['actor_role'])->toBe('Center Coordinator')
        ->and($rejection['reason'])->toBe('No field visit record');
});

it('blocks payroll requests when no coordinator or project manager is assigned', function () {
    $f = centerApprovalFixture(false);
    $f['projectHead']->headedCenters()->detach();

    expect(fn () => submitAbsentCorrection($f))->toThrow(PayrollException::class, 'No Center Coordinator or Project Manager');
    expect(fn () => $f['service']->requestAdvance($f['centerManager'], [
        'employee_id' => $f['empA']->id,
        'amount' => '1500',
        'reason' => 'Family need',
        'recovery_method' => 'full',
        'recovery_start' => '2027-01-01',
    ]))->toThrow(PayrollException::class, 'No Center Coordinator or Project Manager');
});

it('accepts the project manager alone as the center approver when no coordinator is assigned', function () {
    $f = centerApprovalFixture(false);
    $correction = submitAbsentCorrection($f);
    $f['service']->decideCorrection($f['projectHead'], $correction, 'approve');

    expect($correction->fresh()->status)->toBe('pending_director');
});

it('routes a salary sheet through one center approver and the director without marking it paid', function () {
    $f = centerApprovalFixture();
    $run = calculatedMarchRun($f);
    $run = $f['service']->submitRun($f['centerManager'], $run->fresh());
    expect($run->status)->toBe(PayrollRun::PENDING_COORDINATOR);

    expect(fn () => $f['service']->decideRun($f['centerManager'], $run->fresh(), 'approve'))->toThrow(PayrollException::class);
    expect(fn () => $f['service']->decideRun($f['director'], $run->fresh(), 'approve'))->toThrow(PayrollException::class);

    Sanctum::actingAs($f['projectHead']);
    $pending = collect($this->getJson('/api/payroll/runs?tab=pending')->assertOk()->json('data'))->firstWhere('id', $run->id);
    expect($pending['can_decide'])->toBeTrue()
        ->and($pending['center_name'])->toBe('Center A')
        ->and($pending['employees'])->toBe(1)
        ->and($pending['submitted_by'])->toBe('CM');

    $f['service']->decideRun($f['coordinator'], $run->fresh(), 'approve');
    expect(fn () => $f['service']->decideRun($f['projectHead'], $run->fresh(), 'approve'))->toThrow(PayrollException::class, 'not waiting');

    $pmView = collect($this->getJson('/api/payroll/runs?tab=pending')->assertOk()->json('data'))->firstWhere('id', $run->id);
    expect($pmView['can_decide'])->toBeFalse();
    expect($this->getJson('/api/payroll/dashboard?year=2026&month=3')->assertOk()->json('data.awaiting_me.runs'))->toBe(0);

    Sanctum::actingAs($f['director']);
    expect($this->getJson('/api/payroll/dashboard?year=2026&month=3')->assertOk()->json('data.awaiting_me.runs'))->toBe(1);
    $f['service']->decideRun($f['director'], $run->fresh(), 'approve');
    expect($run->fresh()->status)->toBe(PayrollRun::APPROVED)
        ->and($run->fresh()->lines->every(fn ($line) => $line->payment_status === 'unpaid'))->toBeTrue();
    expect(fn () => $f['service']->updateAdjustment($f['centerManager'], $run->fresh()->lines->first(), ['incentive' => '10', 'reason' => 'Late']))
        ->toThrow(PayrollException::class);
});

it('requires a reason to reject a salary sheet and lets the manager resubmit after a return', function () {
    $f = centerApprovalFixture();
    $run = $f['service']->submitRun($f['centerManager'], calculatedMarchRun($f)->fresh());

    expect(fn () => $f['service']->decideRun($f['projectHead'], $run->fresh(), 'reject'))->toThrow(PayrollException::class);
    $f['service']->decideRun($f['projectHead'], $run->fresh(), 'return', 'Recheck attendance');
    expect($run->fresh()->status)->toBe(PayrollRun::RETURNED);

    $again = $f['service']->generate($f['centerManager'], $f['centerA']->id, 2026, 3);
    expect($again->id)->toBe($run->id);
    expect($f['service']->submitRun($f['centerManager'], $again->fresh())->status)->toBe(PayrollRun::PENDING_COORDINATOR);
});

it('sends a center manager submitted advance straight to center approval and never marks it paid on approval', function () {
    $f = centerApprovalFixture();
    $advance = $f['service']->requestAdvance($f['centerManager'], [
        'employee_id' => $f['empA']->id,
        'amount' => '1500',
        'reason' => 'Family need',
        'recovery_method' => 'full',
        'recovery_start' => '2027-01-01',
    ]);
    expect($advance->status)->toBe(SalaryAdvanceRequest::PENDING_COORDINATOR);
    expect(fn () => $f['service']->requestAdvance($f['centerManager'], [
        'employee_id' => $f['empA']->id,
        'amount' => '500',
        'reason' => 'Duplicate',
        'recovery_method' => 'full',
        'recovery_start' => '2027-01-01',
    ]))->toThrow(PayrollException::class, 'already has');
    expect(fn () => $f['service']->decideAdvance($f['centerManager'], $advance, 'approve'))->toThrow(PayrollException::class);

    Sanctum::actingAs($f['coordinator']);
    $row = collect($this->getJson('/api/payroll/advances?tab=pending')->assertOk()->json('data'))->firstWhere('id', $advance->id);
    expect($row['employee_name'])->toBe('Emp A')
        ->and($row['center_name'])->toBe('Center A')
        ->and($row['can_decide'])->toBeTrue()
        ->and($row['status_label'])->toBe('Pending center approval');

    $f['service']->decideAdvance($f['projectHead'], $advance, 'approve');
    expect(fn () => $f['service']->decideAdvance($f['coordinator'], $advance->fresh(), 'approve'))->toThrow(PayrollException::class, 'not waiting');
    $f['service']->decideAdvance($f['director'], $advance->fresh(), 'approve', ['approved_amount' => '1500']);
    expect($advance->fresh()->status)->toBe(SalaryAdvanceRequest::APPROVED);
});

it('keeps project managers inside their assigned centers', function () {
    $f = centerApprovalFixture();
    $correction = submitAbsentCorrection($f);

    Sanctum::actingAs($f['idlePm']);
    $this->getJson('/api/payroll/dashboard')->assertOk();
    expect($this->getJson('/api/payroll/corrections')->assertOk()->json('data'))->toBe([])
        ->and($this->getJson('/api/payroll/advances')->assertOk()->json('data'))->toBe([])
        ->and($this->getJson('/api/payroll/runs')->assertOk()->json('data'))->toBe([]);
    $this->postJson('/api/payroll/corrections/'.$correction->id.'/decide', ['decision' => 'approve'])->assertStatus(422);
    $this->getJson('/api/payroll/corrections?center_id='.$f['centerA']->id)->assertStatus(422);

    Sanctum::actingAs($f['projectHead']);
    $this->getJson('/api/payroll/corrections?center_id='.$f['centerB']->id)->assertStatus(422);
    $row = collect($this->getJson('/api/payroll/corrections?tab=pending')->assertOk()->json('data'))->firstWhere('id', $correction->id);
    expect($row['can_decide'])->toBeTrue()
        ->and($row['pending_with']['label'])->toBe('Center Coordinator / Project Manager');
});
