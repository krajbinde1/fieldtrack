<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('lets an active project manager sign in and view scoped dashboard data', function () {
    $org = seedOrg();
    $org['projectHead']->update(['is_active' => true]);
    $org['projectHead']->headedSchemes()->syncWithoutDetaching([$org['projectA']->id]);

    $access = app(OrganizationAccessService::class);

    expect($org['projectHead']->fresh()->canLoginToMobile())->toBeTrue()
        ->and($org['projectHead']->roleEnum()->canAccessWeb())->toBeTrue()
        ->and($access->visibleCenterIds($org['projectHead']))->toContain($org['centerA']->id)
        ->and($access->visibleProjectIds($org['projectHead']))->toContain($org['projectA']->id);

    Sanctum::actingAs($org['projectHead']);

    $this->getJson('/api/me')->assertOk();
    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.role', UserRole::ProjectHead->value);

    $this->getJson('/api/project-manager/projects')->assertOk()
        ->assertJsonFragment(['id' => $org['projectA']->id]);

    $this->getJson('/api/project-manager/centers')->assertOk();
    $this->getJson('/api/project-manager/centers/'.$org['centerB']->id.'/financial-overview')
        ->assertForbidden();

    $this->postJson('/api/project-manager/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 100,
        'income_date' => '2026-07-01',
        'category' => 'Fees',
    ])->assertStatus(404);
});

it('lets project managers assign tasks to coordinators and managers in assigned centers', function () {
    $org = seedOrg();
    $org['projectHead']->update(['is_active' => true]);
    $coord = User::query()->create([
        'name' => 'Coord PM',
        'email' => 'coord-pm@test.local',
        'login_id' => 'coordpm',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coord->coordinatedCenters()->attach($org['centerA']->id);

    Sanctum::actingAs($org['projectHead']);
    $due = now()->addDay()->toDateString();

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $org['centerManager']->id,
        'title' => 'Prepare weekly report',
        'due_date' => $due,
        'priority' => 'normal',
    ])->assertCreated();

    $this->postJson('/api/tasks', [
        'center_id' => $org['centerA']->id,
        'assignee_user_id' => $coord->id,
        'title' => 'Visit partner sites',
        'due_date' => $due,
        'priority' => 'high',
    ])->assertCreated();
});