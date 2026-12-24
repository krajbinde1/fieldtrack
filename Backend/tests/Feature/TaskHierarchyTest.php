<?php

use App\Filament\Pages\AllTeamTasks;
use App\Models\AppNotification;
use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskService;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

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
        ->and($shared->pluck('title')->all())->not->toContain('Director to project manager')
        ->and($shared->pluck('title')->all())->not->toContain('Coordinator to manager')
        ->and($shared->firstWhere('id', $taskId)['assigned_by_name'])->toBe('Second Director')
        ->and($shared->firstWhere('id', $taskId)['assigned_by_designation'])->toBe('Director')
        ->and($shared->firstWhere('id', $taskId)['assignee_designation'])->not->toBeEmpty()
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

it('lets higher authorities monitor subordinate tasks inside assigned centers only', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDays(2)->toDateString();
    $coordinator = taskCoordinator($org);

    Sanctum::actingAs($org['director']);
    $directorTask = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Director employee follow-up',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($coordinator);
    $coordinatorTask = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Coordinator employee checklist',
        'due_date' => $due,
        'priority' => 'high',
    ])->assertCreated()->json('data');

    Sanctum::actingAs($org['centerManager']);
    $managerTask = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Manager employee visit',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated()->json('data');

    $otherManager = User::query()->create([
        'name' => 'Other CM',
        'email' => 'other-cm-hier@test.local',
        'login_id' => 'othercmhier',
        'password' => Hash::make('CenterMgr@123'),
        'role' => 'center_manager',
        'is_active' => true,
    ]);
    $otherManager->managedCenters()->attach($org['centerB']->id);

    foreach ([$org['director'], $coordinator, $org['centerManager']] as $viewer) {
        Sanctum::actingAs($viewer);
        $team = collect($this->getJson('/api/tasks/team')->assertOk()->json('data'));
        expect($team->pluck('title')->all())
            ->toContain('Director employee follow-up')
            ->toContain('Coordinator employee checklist')
            ->toContain('Manager employee visit');

        $pending = collect($this->getJson('/api/tasks/team?status=pending')->assertOk()->json('data'));
        expect($pending->pluck('title')->all())
            ->toContain('Director employee follow-up')
            ->toContain('Coordinator employee checklist')
            ->toContain('Manager employee visit');

        $counts = $this->getJson('/api/tasks/dashboard')->assertOk()->json('data.counts');
        expect($counts['total'])->toBe(3)
            ->and($counts['pending'])->toBe(3);

        $detail = $this->getJson('/api/tasks/'.$managerTask['id'])->assertOk()->json('data');
        expect($detail['assigned_by_name'])->toBe('CM')
            ->and($detail['assigned_by_designation'])->toBe('Center Manager')
            ->and($detail['assignee_name'])->toBe('Emp A')
            ->and($detail['assignee_designation'])->not->toBeEmpty()
            ->and($detail['center_name'])->toBe('Center A')
            ->and($detail['title'])->toBe('Manager employee visit')
            ->and($detail['due_date'])->toBe($due)
            ->and($detail['status'])->toBe('pending')
            ->and($detail['can_edit'])->toBe($viewer->id === $org['centerManager']->id)
            ->and($detail['can_complete'])->toBeFalse();
    }

    Sanctum::actingAs($coordinator);
    $this->patchJson('/api/tasks/'.$managerTask['id'], ['title' => 'Coordinator rewrite'])->assertForbidden();
    $this->postJson('/api/tasks/'.$managerTask['id'].'/complete')->assertForbidden();

    Sanctum::actingAs($org['director']);
    $this->patchJson('/api/tasks/'.$coordinatorTask['id'], ['title' => 'Director rewrite'])->assertForbidden();
    $people = collect($this->getJson('/api/tasks/scope')->assertOk()->json('data.people'));
    expect($people->pluck('name')->all())->toContain('Coordinator')
        ->and($people->pluck('name')->all())->toContain('CM');

    Sanctum::actingAs($org['centerManager']);
    $managerPeople = collect($this->getJson('/api/tasks/scope')->assertOk()->json('data.people'));
    expect($managerPeople->pluck('name')->all())->toContain('Coordinator')
        ->and($managerPeople->pluck('name')->all())->toContain('Director');

    Sanctum::actingAs($org['userA']);
    $own = collect($this->getJson('/api/tasks/team')->assertOk()->json('data'));
    expect($own)->toHaveCount(3)
        ->and($own->pluck('assignee_name')->unique()->all())->toBe(['Emp A']);
    $this->getJson('/api/tasks/'.$managerTask['id'])->assertOk();

    Sanctum::actingAs($org['centerManager']);
    $managerOwn = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $coordinator->id,
        'title' => 'Manager cannot assign coordinator',
        'due_date' => $due,
        'priority' => 'normal',
    ]);
    $managerOwn->assertStatus(422);

    $coordinatorToManager = Task::query()->create([
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'assigned_by_user_id' => $coordinator->id,
        'title' => 'Coordinator manager review',
        'assigned_date' => AttendanceCalendar::today()->toDateString(),
        'due_date' => $due,
        'priority' => 'normal',
        'status' => 'pending',
    ]);

    Sanctum::actingAs($org['userA']);
    $this->getJson('/api/tasks/'.$coordinatorToManager->id)->assertForbidden();
    expect(collect($this->getJson('/api/tasks/team')->json('data'))->pluck('title')->all())
        ->not->toContain('Coordinator manager review');

    Sanctum::actingAs($otherManager);
    $this->getJson('/api/tasks/'.$managerTask['id'])->assertForbidden();
    expect($this->getJson('/api/tasks/team')->json('data'))->toBe([]);
    $this->getJson('/api/tasks/dashboard')->assertOk()->assertJsonPath('data.counts.total', 0);

    Livewire::actingAs($coordinator)
        ->test(AllTeamTasks::class)
        ->assertSee('Manager employee visit')
        ->assertSee('Assigned By')
        ->assertSee('Center Manager')
        ->assertSee('Assigned To')
        ->assertSee('Emp A');

    Livewire::actingAs($org['director'])
        ->test(AllTeamTasks::class)
        ->assertSee('Coordinator employee checklist')
        ->assertSee('Manager employee visit');

    Livewire::actingAs($org['centerManager'])
        ->test(AllTeamTasks::class)
        ->assertSee('Director employee follow-up')
        ->assertSee('Coordinator employee checklist');
});
