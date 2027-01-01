<?php

use App\Enums\ExpenseClaimStatus;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\ExpenseClaim;
use Livewire\Livewire;

it('hides edit draft on the finance expense list and keeps view plus pending payment actions', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $pendingId = financeRejectPendingClaim($org, $coordinator);
    $paidId = financeRejectPendingClaim($org, $coordinator);
    $rejectedId = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Edit Draft Finance');
    $pending = ExpenseClaim::query()->findOrFail($pendingId);
    $paid = ExpenseClaim::query()->findOrFail($paidId);
    $rejected = ExpenseClaim::query()->findOrFail($rejectedId);

    $this->actingAs($finance, 'sanctum')->postJson('/api/finance/expenses/'.$paidId.'/pay', [
        'completion_method' => 'vendor_payment',
        'amount' => (float) $paid->total_amount,
        'payment_mode' => 'cash',
        'paid_on' => '2026-12-18',
    ])->assertOk();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$rejectedId.'/reject', ['remarks' => 'Not payable'])
        ->assertOk();

    $this->actingAs($finance, 'web');
    expect(ExpenseClaimResource::canEdit($pending))->toBeFalse()
        ->and(ExpenseClaimResource::canEditDraft($pending))->toBeFalse();

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->assertCanSeeTableRecords([$pending])
        ->assertSee('View')
        ->assertDontSee('Edit Draft')
        ->assertTableActionHidden('edit', $pending)
        ->assertTableActionVisible('view', $pending)
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([$paid->fresh()])
        ->assertDontSee('Edit Draft')
        ->assertTableActionHidden('edit', $paid->fresh())
        ->assertTableActionVisible('view', $paid->fresh())
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected->fresh()])
        ->assertDontSee('Edit Draft')
        ->assertTableActionHidden('edit', $rejected->fresh())
        ->assertTableActionVisible('view', $rejected->fresh())
        ->set('activeTab', 'history')
        ->assertDontSee('Edit Draft');

    Livewire::actingAs($finance)
        ->test(ViewExpenseClaim::class, ['record' => $pendingId])
        ->assertSee('Complete Payment')
        ->assertSee('Reject');

    $this->actingAs($finance)
        ->get('/admin/expense-claims/'.$pendingId.'/edit')
        ->assertForbidden();
    $this->actingAs($finance)
        ->get('/admin/expense-claims/'.$paidId.'/edit')
        ->assertForbidden();
    $this->actingAs($finance)
        ->get('/admin/expense-claims/'.$rejectedId.'/edit')
        ->assertForbidden();
});

it('shows edit draft only for an authorized center manager draft', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'edit-draft-coord');
    $coordinator->forceFill(['must_change_password' => false])->save();

    $draftId = (int) $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', expensePayload(false, true))
        ->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->json('data.id');
    $submittedId = (int) $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated()
        ->json('data.id');
    $draft = ExpenseClaim::query()->findOrFail($draftId);
    $submitted = ExpenseClaim::query()->findOrFail($submittedId);

    $this->actingAs($org['centerManager'], 'web');
    expect(ExpenseClaimResource::canEditDraft($draft))->toBeTrue()
        ->and(ExpenseClaimResource::canEdit($submitted))->toBeFalse()
        ->and(ExpenseClaimResource::canEditDraft($submitted))->toBeFalse();

    Livewire::actingAs($org['centerManager'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'mine')
        ->assertCanSeeTableRecords([$draft])
        ->assertTableActionVisible('edit', $draft)
        ->assertTableActionVisible('view', $draft)
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$submitted])
        ->assertTableActionHidden('edit', $submitted)
        ->assertTableActionVisible('view', $submitted);

    $this->actingAs($org['centerManager'])
        ->get('/admin/expense-claims/'.$draftId.'/edit')
        ->assertOk();
    $this->actingAs($org['centerManager'])
        ->get('/admin/expense-claims/'.$submittedId.'/edit')
        ->assertForbidden();

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '1000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-EDIT-DRAFT',
        'idempotency_key' => 'edit-draft-wallet-fund',
    ])->assertCreated();

    $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses/'.$draftId.'/submit')
        ->assertOk();
    $draft->refresh();
    expect($draft->status)->not->toBe(ExpenseClaimStatus::Draft)
        ->and(ExpenseClaimResource::canEditDraft($draft))->toBeFalse();

    Livewire::actingAs($org['centerManager'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'mine')
        ->assertCanSeeTableRecords([$draft])
        ->assertTableActionHidden('edit', $draft)
        ->assertTableActionVisible('view', $draft);

    $this->actingAs($coordinator, 'web');
    Livewire::actingAs($coordinator)
        ->test(ListExpenseClaims::class)
        ->assertCanSeeTableRecords([$draft])
        ->assertDontSee('Edit Draft')
        ->assertTableActionHidden('edit', $draft)
        ->assertTableActionVisible('view', $draft);

    expect(ExpenseClaimResource::canEdit($draft))->toBeFalse()
        ->and(ExpenseClaimResource::canEditDraft($draft))->toBeFalse();
});

it('hides edit draft for admin and director expense lists', function (string $role) {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $id = financeRejectPendingClaim($org, $coordinator);
    $claim = ExpenseClaim::query()->findOrFail($id);
    $user = $org[$role];

    $this->actingAs($user, 'web');
    expect(ExpenseClaimResource::canEdit($claim))->toBeFalse()
        ->and(ExpenseClaimResource::canEditDraft($claim))->toBeFalse();

    Livewire::actingAs($user)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', $role === 'director' ? 'pending_payment' : 'pending')
        ->assertCanSeeTableRecords([$claim])
        ->assertDontSee('Edit Draft')
        ->assertTableActionHidden('edit', $claim)
        ->assertTableActionVisible('view', $claim);

    $this->actingAs($user)
        ->get('/admin/expense-claims/'.$id.'/edit')
        ->assertForbidden();
})->with(['admin', 'director']);
