<?php

use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseReminderService;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('shows a reminder action only for eligible pending expenses and keeps history on details', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = financeRejectCoordinator($org);
    $pendingId = financeRejectPendingClaim($org, $coordinator);
    $paidId = financeRejectPendingClaim($org, $coordinator);
    $rejectedId = financeRejectPendingClaim($org, $coordinator);
    $finance = financeRejectUser($org, 'Reminder List Finance');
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

    $paid->refresh();
    $rejected->refresh();
    $reminders = app(ExpenseReminderService::class);

    expect($reminders->canSend($org['admin'], $pending))->toBeTrue()
        ->and($reminders->canSend($org['admin'], $paid))->toBeFalse()
        ->and($reminders->canSend($org['admin'], $rejected))->toBeFalse()
        ->and($reminders->canSend($finance, $pending))->toBeFalse()
        ->and($reminders->canSend($org['director'], $pending))->toBeTrue();

    $this->actingAs($org['admin'], 'web');
    Livewire::actingAs($org['admin'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$pending])
        ->assertDontSee('Pending With')
        ->assertDontSee('Pending Since')
        ->assertDontSee('Last Reminder Sent')
        ->assertDontSee('Reminder History')
        ->assertActionVisible(TestAction::make('sendReminder')->table($pending))
        ->callAction(TestAction::make('sendReminder')->table($pending))
        ->assertNotified();

    Livewire::actingAs($org['admin'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'paid')
        ->assertCanSeeTableRecords([$paid])
        ->assertActionHidden(TestAction::make('sendReminder')->table($paid));

    Livewire::actingAs($org['admin'])
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected])
        ->assertActionHidden(TestAction::make('sendReminder')->table($rejected));

    Livewire::actingAs($org['admin'])
        ->test(ViewExpenseClaim::class, ['record' => $pending->getRouteKey()])
        ->assertSee('Pending With')
        ->assertSee('Pending Since')
        ->assertDontSee('Interest status')
        ->assertDontSee('Accrued interest')
        ->assertDontSee('This expense has been approved and can no longer be edited.')
        ->assertActionVisible('sendReminder');

    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->set('activeTab', 'pending_payment')
        ->assertCanSeeTableRecords([$pending])
        ->assertActionHidden(TestAction::make('sendReminder')->table($pending));

    Livewire::actingAs($finance)
        ->test(ViewExpenseClaim::class, ['record' => $pending->getRouteKey()])
        ->assertSee('Complete Payment')
        ->assertDontSee('Send Reminder');

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/finance/expenses/'.$pendingId.'/remind')
        ->assertForbidden();
});
