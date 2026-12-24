<?php

use App\Models\Task;
use App\Models\TaskStep;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('lets the assignee add, update, reorder, and persist optional task steps', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $taskId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'CCTV Camera Installation',
        'due_date' => $due,
        'priority' => 'high',
    ])->assertCreated()->json('data.id');

    Sanctum::actingAs($org['userA']);
    $this->getJson('/api/tasks/'.$taskId)
        ->assertOk()
        ->assertJsonPath('data.has_steps', false)
        ->assertJsonPath('data.can_complete', true);

    $created = $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Find CCTV Vendor'])
        ->assertCreated()
        ->json('data');
    expect($created['steps'])->toHaveCount(1)
        ->and($created['progress_percent'])->toBe(0);

    $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Find CCTV Vendor'])
        ->assertCreated()
        ->assertJsonPath('data.steps_total', 1);

    foreach (['Finalize Deal', 'CCTV Fitting', 'Testing and Final Completion'] as $title) {
        $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => $title])->assertCreated();
    }

    $task = $this->getJson('/api/tasks/'.$taskId)->assertOk()->json('data');
    expect($task['steps_total'])->toBe(4)
        ->and($task['steps'][0]['title'])->toBe('Find CCTV Vendor');

    $first = $task['steps'][0]['id'];
    $second = $task['steps'][1]['id'];
    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$first, [
        'title' => 'Find CCTV Vendor Updated',
        'status' => 'in_progress',
    ])->assertOk()->assertJsonPath('data.steps.0.status', 'in_progress');

    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$first, ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('data.steps_completed', 1)
        ->assertJsonPath('data.progress_percent', 25);

    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$second, ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('data.progress_label', '2/4 Steps Completed — 50%');

    $ids = collect($this->getJson('/api/tasks/'.$taskId)->json('data.steps'))->pluck('id')->reverse()->values()->all();
    $this->postJson('/api/tasks/'.$taskId.'/steps/reorder', ['step_ids' => $ids])
        ->assertOk()
        ->assertJsonPath('data.steps.0.id', $ids[0]);

    $reopened = $this->getJson('/api/tasks/'.$taskId)->assertOk()->json('data');
    expect($reopened['steps_completed'])->toBe(2)
        ->and($reopened['progress_percent'])->toBe(50)
        ->and(collect($reopened['events'])->pluck('event_type')->all())->toContain('step_created', 'step_completed');
});

it('blocks parent completion until every active step is completed and keeps direct completion for tasks without steps', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $plainId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Direct completion task',
        'due_date' => $due,
        'priority' => 'normal',
    ])->json('data.id');
    $stepTaskId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Stepped completion task',
        'due_date' => $due,
        'priority' => 'normal',
    ])->json('data.id');

    Sanctum::actingAs($org['userA']);
    $this->postJson('/api/tasks/'.$plainId.'/complete', ['remarks' => 'Done directly.'])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    $stepId = $this->postJson('/api/tasks/'.$stepTaskId.'/steps', ['title' => 'Prepare tools'])
        ->assertCreated()
        ->json('data.steps.0.id');

    $this->postJson('/api/tasks/'.$stepTaskId.'/complete')
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);

    $this->patchJson('/api/tasks/'.$stepTaskId.'/steps/'.$stepId, ['status' => 'completed'])->assertOk();
    $this->getJson('/api/tasks/'.$stepTaskId)
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.progress_percent', 100);

    $this->postJson('/api/tasks/'.$stepTaskId.'/complete', ['remarks' => 'All steps done.'])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
});

it('lets higher authorities view steps without granting edit rights and blocks outsiders', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $taskId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Visible stepped task',
        'due_date' => $due,
        'priority' => 'normal',
    ])->json('data.id');

    Sanctum::actingAs($org['userA']);
    $stepId = $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Inspect fittings'])
        ->assertCreated()
        ->json('data.steps.0.id');
    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$stepId, ['status' => 'completed'])->assertOk();

    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-steps@test.local',
        'login_id' => 'coordsteps',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    foreach ([$org['centerManager'], $coordinator, $org['projectHead'], $org['director'], $org['admin']] as $viewer) {
        Sanctum::actingAs($viewer);
        $this->getJson('/api/tasks/'.$taskId)
            ->assertOk()
            ->assertJsonPath('data.steps.0.title', 'Inspect fittings')
            ->assertJsonPath('data.steps.0.status', 'completed')
            ->assertJsonPath('data.steps.0.completed_by_name', 'Emp A')
            ->assertJsonPath('data.progress_percent', 100)
            ->assertJsonPath('data.can_manage_steps', false);

        $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Unauthorized step'])->assertForbidden();
        $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$stepId, ['status' => 'pending'])->assertForbidden();
    }

    $outsider = User::query()->where('login_id', '9000000002')->firstOrFail();
    Sanctum::actingAs($outsider);
    $this->getJson('/api/tasks/'.$taskId)->assertForbidden();
    $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Outside step'])->assertForbidden();
});

it('prevents deleting completed steps and unauthorized center access', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $taskId = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Protected stepped task',
        'due_date' => $due,
        'priority' => 'normal',
    ])->json('data.id');

    Sanctum::actingAs($org['userA']);
    $pendingId = $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Incomplete step'])->json('data.steps.0.id');
    $doneId = $this->postJson('/api/tasks/'.$taskId.'/steps', ['title' => 'Finished step'])->json('data.steps.1.id');
    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$doneId, ['status' => 'completed'])->assertOk();

    $this->deleteJson('/api/tasks/'.$taskId.'/steps/'.$doneId)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
    $this->deleteJson('/api/tasks/'.$taskId.'/steps/'.$pendingId)
        ->assertOk()
        ->assertJsonPath('data.steps_total', 1);

    $this->patchJson('/api/tasks/'.$taskId.'/steps/'.$doneId, ['status' => 'pending'])
        ->assertOk()
        ->assertJsonPath('data.steps.0.status', 'pending');

    expect(Task::query()->find($taskId))->not->toBeNull()
        ->and(TaskStep::withTrashed()->where('task_id', $taskId)->count())->toBe(2);
});
