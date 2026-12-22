<?php

use App\Enums\UserRole;
use App\Models\AppNotification;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use Illuminate\Support\Facades\Hash;

function multiDirector(array $org, string $suffix): User
{
    $director = User::query()->create([
        'name' => 'Director '.$suffix,
        'email' => 'dir-'.$suffix.'@test.local',
        'login_id' => 'dir'.$suffix,
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Director->value,
        'is_active' => true,
    ]);
    $director->directedCenters()->attach($org['centerA']->id);

    return $director;
}

function expenseReadyForDirectors(array $org): int
{
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'multi-coord', 'Multi Coord');

    $id = test()->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated()
        ->json('data.id');

    test()->actingAs($org['centerManager'], 'sanctum')
        ->postJson('/api/manager/expenses/'.$id.'/approve', ['remarks' => 'Manager ok'])
        ->assertOk();
    test()->actingAs($coordinator, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Coordinator ok'])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_director');

    return $id;
}

it('requires every assigned director to approve before finance payment', function () {
    $org = seedOrg();
    $second = multiDirector($org, 'two');
    $id = expenseReadyForDirectors($org);

    $claim = ExpenseClaim::query()->findOrFail($id);
    expect($claim->required_director_user_ids)->toEqualCanonicalizing([
        (int) $org['director']->id,
        (int) $second->id,
    ]);

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Director A'])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_director')
        ->assertJsonPath('data.status_label', 'Partially Approved – Pending Director')
        ->assertJsonPath('data.director_approval_progress', '1/2')
        ->assertJsonPath('data.can_decide', false);

    test()->actingAs($second, 'sanctum')
        ->getJson('/api/director/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.can_decide', true);

    test()->actingAs($second, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'Director B'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.status_label', 'Approved – Pending Payment')
        ->assertJsonPath('data.director_approval_progress', '2/2');

    expect(ExpenseApproval::query()->where('expense_claim_id', $id)->where('level', 3)->where('action', 'approved')->count())->toBe(2);

    test()->actingAs(financePayer($id), 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'upi',
            'reference_number' => 'UTR1',
            'paid_on' => '2026-11-23',
        ])
        ->assertOk();
});

it('allows parallel director approvals in any order and blocks duplicate approvals', function () {
    $org = seedOrg();
    $second = multiDirector($org, 'order');
    $id = expenseReadyForDirectors($org);

    test()->actingAs($second, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'B first'])
        ->assertOk()
        ->assertJsonPath('data.director_approval_progress', '1/2');

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'A second'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertForbidden();
});

it('rejects immediately when any director rejects and preserves prior approvals', function () {
    $org = seedOrg();
    $second = multiDirector($org, 'reject');
    $id = expenseReadyForDirectors($org);

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['remarks' => 'A ok'])
        ->assertOk();

    test()->actingAs($second, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/reject', ['remarks' => 'Not valid'])
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertForbidden();

    expect(ExpenseApproval::query()->where('expense_claim_id', $id)->where('level', 3)->count())->toBe(2)
        ->and(ExpenseApproval::query()->where('expense_claim_id', $id)->where('level', 3)->where('action', 'approved')->count())->toBe(1);
});

it('keeps actionable pending lists accurate per director', function () {
    $org = seedOrg();
    $second = multiDirector($org, 'queue');
    $id = expenseReadyForDirectors($org);
    $third = multiDirector($org, 'queue3');

    test()->actingAs($org['director'], 'sanctum')
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonFragment(['id' => $id]);
    test()->actingAs($second, 'sanctum')
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonFragment(['id' => $id]);

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertOk();

    test()->actingAs($org['director'], 'sanctum')
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonMissing(['id' => $id]);
    test()->actingAs($second, 'sanctum')
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonFragment(['id' => $id]);
    test()->actingAs($third, 'sanctum')
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonMissing(['id' => $id]);

    expect(AppNotification::query()->where('type', 'expense_pending_level_3')->where('dedupe_key', 'expense_pending_level_3:'.$id.':'.$org['director']->id)->value('read_at'))->not->toBeNull();
});

it('blocks unauthorized directors and finance payment before all approvals', function () {
    $org = seedOrg();
    $second = multiDirector($org, 'auth');
    $outside = multiDirector($org, 'outside');
    $outside->directedCenters()->detach($org['centerA']->id);
    $outside->directedCenters()->attach($org['centerB']->id);

    $id = expenseReadyForDirectors($org);

    test()->actingAs($outside, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertForbidden();

    test()->actingAs($org['director'], 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertOk();

    test()->actingAs(financePayer($id), 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'upi',
            'reference_number' => 'EARLY',
            'paid_on' => '2026-11-23',
        ])
        ->assertStatus(422);

    expect(app(ExpenseClaimService::class)->canRecordPayment(financePayer($id), ExpenseClaim::query()->findOrFail($id)))->toBeFalse();

    test()->actingAs($second, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertOk();

    expect(app(ExpenseClaimService::class)->canRecordPayment(financePayer($id), ExpenseClaim::query()->findOrFail($id)))->toBeTrue();
});