<?php

use App\Models\AppNotification;
use App\Models\ExpenseClaim;
use App\Support\NotificationRoutes;
use Laravel\Sanctum\Sanctum;

it('returns expense approval alert details only for eligible approvers', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'alert-coord', 'Alert Coord');

    $id = test()->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated()
        ->json('data.id');

    $managerNotice = AppNotification::query()
        ->where('user_id', $org['centerManager']->id)
        ->where('type', 'expense_pending_level_1')
        ->firstOrFail();

    Sanctum::actingAs($org['centerManager']);
    test()->getJson('/api/notifications/'.$managerNotice->id.'/expense-approval-alert')
        ->assertOk()
        ->assertJsonPath('eligible', true)
        ->assertJsonPath('data.claim_number', ExpenseClaim::query()->findOrFail($id)->claim_number)
        ->assertJsonPath('data.route', '/manager/expenses/'.$id)
        ->assertJsonPath('data.approval_stage', 'Center Manager — waiting on CM');

    Sanctum::actingAs($org['userA']);
    test()->getJson('/api/notifications/'.$managerNotice->id.'/expense-approval-alert')
        ->assertForbidden();

    test()->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/expenses/'.$id.'/approve', ['remarks' => 'Manager ok'])
        ->assertOk();
    test()->actingAs($coordinator, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Coordinator ok'])
        ->assertOk();

    $directorNotice = AppNotification::query()
        ->where('user_id', $org['director']->id)
        ->where('type', 'expense_pending_level_3')
        ->firstOrFail();

    Sanctum::actingAs($org['centerManager']);
    test()->getJson('/api/notifications/'.$directorNotice->id.'/expense-approval-alert')
        ->assertForbidden();

    Sanctum::actingAs($org['director']);
    test()->getJson('/api/notifications/'.$directorNotice->id.'/expense-approval-alert')
        ->assertOk()
        ->assertJsonPath('eligible', true)
        ->assertJsonPath('data.route', '/director/expenses/'.$id);

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Director ok'])
        ->assertOk();

    Sanctum::actingAs($org['director']);
    test()->getJson('/api/notifications/'.$directorNotice->id.'/expense-approval-alert')
        ->assertOk()
        ->assertJsonPath('eligible', false);
});

it('marks actionable expense approval notifications as urgent for push delivery', function () {
    expect(NotificationRoutes::urgent('expense_pending_level_1'))->toBeTrue()
        ->and(NotificationRoutes::urgent('expense_pending_level_2'))->toBeTrue()
        ->and(NotificationRoutes::urgent('expense_pending_level_3'))->toBeTrue()
        ->and(NotificationRoutes::urgent('expense_pending_payment'))->toBeFalse()
        ->and(NotificationRoutes::urgent('expense_submitted'))->toBeFalse();
});