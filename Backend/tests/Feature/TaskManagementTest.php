<?php

use App\Filament\Pages\AllTeamTasks;
use App\Filament\Pages\AssignTask;
use App\Filament\Pages\MyTasks;
use App\Filament\Pages\TaskDashboard;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

it('lets a director assign a center manager and keeps other centers closed', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDays(2)->toDateString();

    Sanctum::actingAs($org['director']);
    $created = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Confirm tomorrow admissions',
        'description' => 'Call the pending families.',
        'due_date' => $due,
        'priority' => 'high',
    ])->assertCreated()
        ->assertJsonPath('data.assigned_by_name', 'Director')
        ->assertJsonPath('data.assignee_name', 'CM')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.priority', 'high');
    $taskId = $created->json('data.id');

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Director can assign a trainer directly',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    $outside = User::query()->create([
        'name' => 'Other Director',
        'email' => 'other-director@test.local',
        'login_id' => 'otherdirector',
        'password' => Hash::make('Director@123'),
        'role' => 'director',
        'is_active' => true,
    ]);
    $outside->directedCenters()->attach($org['centerB']->id);

    Sanctum::actingAs($outside);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Wrong center',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertStatus(422)->assertJsonValidationErrors(['center_id']);

    expect(AppNotification::query()->where('user_id', $org['centerManager']->id)->where('type', 'task_assigned')->count())->toBe(1);

    Livewire::actingAs($org['centerManager'])
        ->test(MyTasks::class)
        ->assertSee('Confirm tomorrow admissions')
        ->assertSee('Assigned By')
        ->assertSee('Director')
        ->call('complete', $taskId, 'Families contacted.')
        ->assertSee('Completed');

    expect(AppNotification::query()->where('user_id', $org['director']->id)->where('type', 'task_completed')->count())->toBe(1);

    Livewire::actingAs($org['director'])
        ->test(AllTeamTasks::class)
        ->assertSee('Assigned To')
        ->assertSee('CM')
        ->assertSee('Completed');
});

it('limits coordinators to authorized centers and lower-level recipients', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->addDay()->toDateString();
    $coordinator = User::query()->create([
        'name' => 'Coordinator',
        'email' => 'coord-tasks@test.local',
        'login_id' => 'coordtasks',
        'password' => Hash::make('Coordinator@123'),
        'role' => 'center_coordinator',
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    $otherManager = User::query()->create([
        'name' => 'Other CM',
        'email' => 'other-cm@test.local',
        'login_id' => 'othercm',
        'password' => Hash::make('CenterMgr@123'),
        'role' => 'center_manager',
        'is_active' => true,
    ]);
    $otherManager->managedCenters()->attach($org['centerB']->id);

    Sanctum::actingAs($coordinator);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Prepare the weekly report',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Coordinator can assign staff directly',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerB']->id,
        'assignee_user_id' => $otherManager->id,
        'title' => 'Outside center',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertStatus(422);

    $mine = $this->actingAs($org['centerManager'], 'sanctum')->getJson('/api/tasks')->assertOk()->json('data');
    expect(collect($mine)->pluck('title')->all())->toContain('Prepare the weekly report')
        ->and($mine[0]['assigned_by_name'])->toBe('Coordinator');
});

it('lets a center manager assign an employee and records completion for the creator', function () {
    $org = seedOrg();
    $yesterday = AttendanceCalendar::today()->subDay()->toDateString();
    $tomorrow = AttendanceCalendar::today()->addDay()->toDateString();

    Sanctum::actingAs($org['centerManager']);
    $created = $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Collect field photos',
        'description' => 'Three visits.',
        'due_date' => $tomorrow,
        'priority' => 'normal',
    ])->assertCreated();
    $taskId = $created->json('data.id');

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerB']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Wrong center',
        'due_date' => $tomorrow,
        'priority' => 'normal',
    ])->assertStatus(422);

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Overdue visit',
        'due_date' => $yesterday,
        'priority' => 'high',
    ])->assertCreated();

    Sanctum::actingAs($org['userA']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Employees cannot assign',
        'due_date' => $tomorrow,
        'priority' => 'normal',
    ])->assertForbidden();

    $pending = collect($this->getJson('/api/tasks?filter=pending')->assertOk()->json('data'));
    expect($pending)->toHaveCount(1)
        ->and($pending->first()['title'])->toBe('Collect field photos')
        ->and($pending->pluck('assigned_by_name')->unique()->all())->toBe(['CM']);

    $overdue = collect($this->getJson('/api/tasks?filter=overdue')->assertOk()->json('data'));
    expect($overdue)->toHaveCount(1)
        ->and($overdue->first()['title'])->toBe('Overdue visit')
        ->and($overdue->first()['is_overdue'])->toBeTrue();

    $completed = $this->postJson('/api/tasks/'.$taskId.'/complete', [
        'remarks' => 'Photos uploaded.',
    ])->assertOk()->json('data');
    expect($completed['status'])->toBe('completed')
        ->and($completed['completed_at'])->not->toBeNull()
        ->and($completed['completion_remarks'])->toBe('Photos uploaded.');

    $notice = AppNotification::query()->where('user_id', $org['centerManager']->id)->where('type', 'task_completed')->first();
    expect($notice)->not->toBeNull()
        ->and($notice->body)->toContain('Emp A')
        ->and($notice->body)->toContain('Collect field photos')
        ->and($notice->data['route'])->toBe('/tasks/'.$taskId);

    expect($this->getJson('/api/tasks?filter=completed')->json('data'))->toHaveCount(1);

    Sanctum::actingAs($org['centerManager']);
    $this->postJson('/api/tasks/'.$taskId.'/complete')->assertForbidden();
    $assigned = collect($this->getJson('/api/tasks/assigned?filter=completed')->assertOk()->json('data'));
    expect($assigned)->toHaveCount(1)
        ->and($assigned->first()['assignee_name'])->toBe('Emp A')
        ->and($assigned->first()['status'])->toBe('completed')
        ->and($assigned->first()['can_complete'])->toBeFalse();

    Livewire::actingAs($org['userA']);
    expect(MyTasks::canAccess())->toBeFalse();

    Livewire::actingAs($org['centerManager'])
        ->test(AllTeamTasks::class)
        ->assertSee('Collect field photos')
        ->assertSee('Assigned To')
        ->assertSee('Emp A')
        ->assertSee('Completed');

    Livewire::actingAs($org['centerManager'])
        ->test(AssignTask::class)
        ->set('centerId', $org['centerA']->id)
        ->set('assigneeRole', 'employee')
        ->set('assigneeId', $org['userA']->id)
        ->set('titleText', 'File the register')
        ->set('dueDate', $tomorrow)
        ->set('priority', 'high')
        ->call('save')
        ->assertHasNoErrors();

    expect(AppNotification::query()->where('user_id', $org['userA']->id)->where('type', 'task_assigned')->count())->toBe(3);
});

it('blocks admin from assigning tasks and lets project managers assign', function () {
    $org = seedOrg();
    $due = AttendanceCalendar::today()->toDateString();

    Sanctum::actingAs($org['admin']);
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Admin cannot assign',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertForbidden();

    Sanctum::actingAs($org['projectHead']);
    $this->getJson('/api/tasks')->assertOk();
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Project manager assignment',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    Livewire::actingAs($org['admin'])
        ->test(TaskDashboard::class)
        ->assertSee('Total Tasks')
        ->assertSee('Pending Tasks');
});

it('auto-selects a single authorized center and loads center-specific assignees', function () {
    $org = seedOrg();
    Sanctum::actingAs($org['centerManager']);

    $form = $this->getJson('/api/tasks/form')->assertOk()->json('data');
    expect($form['selected_center_id'])->toBe($org['centerA']->id)
        ->and(collect($form['centers'])->pluck('id')->all())->toBe([$org['centerA']->id]);

    $people = collect($this->getJson('/api/tasks/assignees?center_id='.$org['centerA']->id)->assertOk()->json('data'));
    expect($people->pluck('id')->all())->toContain($org['userA']->id)
        ->and($people->pluck('id')->all())->not->toContain($org['centerManager']->id);

    $this->getJson('/api/tasks/assignees?center_id='.$org['centerB']->id)->assertForbidden();
});

it('requires a center choice when multiple centers are authorized and records today or tomorrow due dates', function () {
    $org = seedOrg();
    $org['centerManager']->managedCenters()->syncWithoutDetaching([$org['centerB']->id]);
    Sanctum::actingAs($org['centerManager']);

    $form = $this->getJson('/api/tasks/form')->assertOk()->json('data');
    expect($form['selected_center_id'])->toBeNull()
        ->and(collect($form['centers'])->pluck('id')->all())->toContain($org['centerA']->id, $org['centerB']->id);

    $today = AttendanceCalendar::today()->toDateString();
    $tomorrow = AttendanceCalendar::today()->addDay()->toDateString();
    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Complete today register',
        'due_date' => $today,
        'priority' => 'normal',
    ])->assertCreated()->assertJsonPath('data.due_date', $today);

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['userA']->id,
        'title' => 'Prepare tomorrow visit',
        'due_date' => $tomorrow,
        'priority' => 'high',
    ])->assertCreated()->assertJsonPath('data.due_date', $tomorrow);

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['director']->id,
        'title' => 'Unauthorized recipient',
        'due_date' => $today,
        'priority' => 'normal',
    ])->assertStatus(422);
});
