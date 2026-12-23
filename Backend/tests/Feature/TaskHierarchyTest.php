<?php

use App\Models\AppNotification;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskService;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

function secondDirector(array $org): User
{
    $director = User::query()->create([
        'name' => 'Second Director',
        'email' => 'second-director@test.local',
        'login_id' => 'seconddirector',
        'password' => Hash::make('Director@123'),
        'role' => 'director',
        'is_active' => true,
    ]);
    $director->directedCenters()->attach([$org['centerA']->id, $org['centerB']->id]);

    return $director;
}

function taskCoordinator(array $org): User
{
    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-hier@test.local',
        'login_id' => 'coordhier',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

it('lets both directors assign independently across skipped hierarchy levels', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDays(3)->toDateString();
    $second = secondDirector($org);
    $coordinator = taskCoordinator($org);

    Sanctum::actingAs($org['director']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['projectHead']->id,
        'title' => 'Director to project manager',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    Sanctum::actingAs($second);
    $created = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Director to trainer',
        'due_date' => $due,
        'priority' => 'high',
    ])->assertCreated();
    $taskId = $created->json('data.id');

    Sanctum::actingAs($org['projectHead']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $coordinator->id,
        'title' => 'PM to coordinator',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'PM to center manager',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    Sanctum::actingAs($coordinator);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Coordinator to manager',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Manager to trainer',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    Sanctum::actingAs($org['userA']);
    $shared = collect($this->getJson('/api/tasks/team')->assertOk()->json('data'));
    expect($shared->pluck('title')->all())->toContain('Director to trainer')
        ->and($shared->firstWhere('id', $taskId)['assigned_by_name'])->toBe('Second Director')
        ->and($shared->firstWhere('id', $taskId)['can_complete'])->toBeTrue();

    Sanctum::actingAs($org['centerManager']);
    $visible = collect($this->getJson('/api/tasks/team')->assertOk()->json('data'));
    expect($visible->pluck('title')->all())->toContain('Director to trainer')
        ->and($visible->firstWhere('id', $taskId)['can_complete'])->toBeFalse()
        ->and($visible->firstWhere('id', $taskId)['can_edit'])->toBeFalse();

    $this->postJson('/api/tasks/'.$taskId.'/complete')->assertForbidden();
    $this->patchJson('/api/tasks/'.$taskId, ['title' => 'Hijack'])->assertForbidden();

    Sanctum::actingAs($org['director']);
    $this->getJson('/api/tasks/'.$taskId)->assertOk()->assertJsonPath('data.title', 'Director to trainer');
    $dashboard = $this->getJson('/api/tasks/dashboard')->assertOk()->json('data.counts');
    expect($dashboard['total'])->toBe($dashboard['pending'] + $dashboard['completed'] + $dashboard['overdue']);

    $centers = $this->getJson('/api/tasks/centers')->assertOk()->json('data');
    expect(collect($centers)->firstWhere('id', $org['centerA']->id)['total'])->toBeGreaterThan(0);

    $people = $this->getJson('/api/tasks/people')->assertOk()->json('data');
    expect(collect($people)->pluck('name')->all())->toContain('Emp A');

    $org['empA']->assignedCenters()->sync([$org['centerA']->id, $org['centerB']->id]);
    Sanctum::actingAs($org['director']);
    $centerBRoles = collect($this->getJson('/api/tasks/roles?center_id='.$org['centerB']->id)->assertOk()->json('data'));
    $centerBPeople = collect($this->getJson('/api/tasks/assignees?center_id='.$org['centerB']->id.'&role=employee')->assertOk()->json('data'));
    expect($centerBRoles->pluck('value')->all())->toContain('employee')
        ->and($centerBPeople->pluck('name')->all())->toContain('Emp A');
});

it('rejects upward and cross-center assignment and hides unassigned centers', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();
    $coordinator = taskCoordinator($org);

    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $coordinator->id,
        'title' => 'Upward assignment',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertStatus(422);

    Sanctum::actingAs($org['projectHead']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerB']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Cross center',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertStatus(422);

    $outside = User::query()->create([
        'name' => 'Limited Director',
        'email' => 'limited-director@test.local',
        'login_id' => 'limiteddirector',
        'password' => Hash::make('Director@123'),
        'role' => 'director',
        'is_active' => true,
    ]);
    $outside->directedCenters()->attach($org['centerB']->id);

    Sanctum::actingAs($org['director']);
    $taskId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Center A only',
        'due_date' => $due,
        'priority' => 'normal',
    ])->json('data.id');

    Sanctum::actingAs($outside);
    $this->getJson('/api/tasks/'.$taskId)->assertForbidden();
    $this->getJson('/api/tasks/dashboard')->assertOk();
    expect($this->getJson('/api/tasks/team')->json('data'))->toBe([]);
});

it('keeps dashboard counts aligned with mutually exclusive statuses and deduplicates notifications', function () {
    $org = seedOrg();
    $yesterday = AttendanceCalendar::today()->subDay()->toDateString();
    $today = AttendanceCalendar::today()->toDateString();
    $tomorrow = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $pendingId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Pending visit',
        'due_date' => $tomorrow,
        'priority' => 'normal',
    ])->json('data.id');
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Due today visit',
        'due_date' => $today,
        'priority' => 'normal',
    ])->assertCreated();
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Late visit',
        'due_date' => $yesterday,
        'priority' => 'high',
    ])->assertCreated();

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Pending visit',
        'due_date' => $tomorrow,
        'priority' => 'normal',
    ])->assertCreated();

    expect(Task::query()->where('title', 'Pending visit')->count())->toBe(1);

    Sanctum::actingAs($org['userA']);
    $this->postJson('/api/tasks/'.$pendingId.'/complete', ['remarks' => 'Done'])->assertOk();

    Sanctum::actingAs($org['centerManager']);
    $counts = $this->getJson('/api/tasks/dashboard')->assertOk()->json('data.counts');
    expect($counts['pending'])->toBe(1)
        ->and($counts['overdue'])->toBe(1)
        ->and($counts['completed'])->toBe(1)
        ->and($counts['total'])->toBe(3);

    $filtered = collect($this->getJson('/api/tasks/team?assignment=assigned_by_me&status=completed')->assertOk()->json('data'));
    expect($filtered)->toHaveCount(1)
        ->and($filtered->first()['completion_remarks'])->toBe('Done');

    app(TaskService::class)->notifyDueAndOverdue();
    app(TaskService::class)->notifyDueAndOverdue();
    expect(AppNotification::query()->where('type', 'task_due_today')->count())->toBe(1)
        ->and(AppNotification::query()->where('type', 'task_overdue')->count())->toBe(2);
});
