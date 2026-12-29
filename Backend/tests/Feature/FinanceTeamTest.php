<?php

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\UserRole;
use App\Filament\Pages\AddCenterWalletFunds;
use App\Filament\Pages\FinanceAssignedCenters;
use App\Filament\Pages\FinanceDashboard;
use App\Filament\Pages\FinancePaymentReports;
use App\Filament\Resources\Attendances\AttendanceResource;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Filament\Resources\ExpenseClaims\Pages\ViewExpenseClaim;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\OrgUsers\Pages\CreateOrgUser;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Models\AppNotification;
use App\Models\CenterWalletTransaction;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\ExpensePayment;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\OrganizationAccessService;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function financeNavigationLabels(): array
{
    app()->forgetInstance(NavigationManager::class);
    $labels = [];
    foreach (filament()->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
    }

    return $labels;
}

function financeApprovedClaim(array $org, int $centerId, int $employeeId, int $createdBy, string $number, string $amount): ExpenseClaim
{
    $claim = ExpenseClaim::query()->create([
        'employee_id' => $employeeId,
        'center_id' => $centerId,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $createdBy,
        'claim_number' => $number,
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::Unpaid,
        'current_level' => 3,
        'total_amount' => $amount,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    ExpenseApproval::query()->create([
        'expense_claim_id' => $claim->id,
        'level' => 3,
        'action' => 'approved',
        'user_id' => $org['director']->id,
        'approver_name' => 'Director',
        'role' => 'Director',
    ]);

    return $claim;
}

it('lets admin and director manage finance users and keeps them on assigned centers', function () {
    $org = seedOrg();
    $access = app(OrganizationAccessService::class);
    $coordinator = User::query()->create([
        'name' => 'Coord',
        'email' => 'coord-finance@test.local',
        'login_id' => 'coord-finance',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    expect($access->creatableOrgUserRoles($org['admin']))->toContain(UserRole::FinanceTeam->value)
        ->and($access->creatableOrgUserRoles($org['director']))->toContain(UserRole::FinanceTeam->value)
        ->and($access->creatableOrgUserRoles($coordinator))->not->toContain(UserRole::FinanceTeam->value)
        ->and(UserRole::mobileValues())->toContain(UserRole::FinanceTeam->value)
        ->and(UserRole::mobileValues())->toContain(UserRole::ProjectHead->value)
        ->and(UserRole::FinanceTeam->canAccessWeb())->toBeTrue();

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->set('data.role', UserRole::FinanceTeam->value)
        ->set('data.name', 'Finance Admin Made')
        ->set('data.login_id', 'financeadmin')
        ->set('data.email', 'financeadmin@fieldtrack.local')
        ->set('data.password', 'Finance@123')
        ->set('data.financeCenters', [(string) $org['centerA']->id, (string) $org['centerB']->id])
        ->set('data.is_active', true)
        ->set('data.must_change_password', false)
        ->call('create')
        ->assertHasNoFormErrors();

    $finance = User::query()->where('login_id', 'financeadmin')->firstOrFail();
    expect($finance->role)->toBe(UserRole::FinanceTeam->value)
        ->and($finance->financeCenters()->pluck('centers.id')->all())->toEqualCanonicalizing([
            $org['centerA']->id,
            $org['centerB']->id,
        ])
        ->and($finance->canLoginToMobile())->toBeTrue()
        ->and($finance->shouldLockMobileDevice())->toBeFalse()
        ->and($finance->assignedCenterNames())->toEqualCanonicalizing(['Center A', 'Center B']);

    $login = $this->postJson('/api/login', [
        'login_id' => 'financeadmin',
        'password' => 'Finance@123',
        'device_id' => 'finance-phone',
    ])->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.role', UserRole::FinanceTeam->value)
        ->assertJsonPath('user.must_change_password', false)
        ->assertJsonMissing(['otp' => true]);

    $this->app['auth']->forgetGuards();
    $this->withToken($login->json('token'))
        ->getJson('/api/finance/dashboard')
        ->assertOk()
        ->assertJsonPath('data.assigned_centers', 2);
    $this->withToken($login->json('token'))
        ->postJson('/api/wallets/fund-transfers', [
            'center_id' => $org['centerA']->id,
            'amount' => 10,
        ])
        ->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');

    Livewire::actingAs($org['director'])
        ->test(EditOrgUser::class, ['record' => $finance->id])
        ->set('data.financeCenters', [(string) $org['centerA']->id])
        ->set('data.is_active', false)
        ->call('save')
        ->assertHasNoFormErrors();

    $finance->refresh();
    expect($finance->is_active)->toBeFalse()
        ->and($finance->financeCenters()->pluck('centers.id')->all())->toBe([$org['centerA']->id])
        ->and($finance->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    Livewire::actingAs($org['admin'])
        ->test(EditOrgUser::class, ['record' => $finance->id])
        ->set('data.financeCenters', [(string) $org['centerA']->id, (string) $org['centerB']->id])
        ->set('data.is_active', true)
        ->call('save')
        ->assertHasNoFormErrors();

    $finance->refresh();
    expect($access->visibleCenterIds($finance))->toEqualCanonicalizing([$org['centerA']->id, $org['centerB']->id]);

    $this->flushSession();
    $this->actingAs($finance);
    expect(financeNavigationLabels())->toEqualCanonicalizing([
        'Main Dashboard',
        'Assigned Centers',
        'Expenses',
        'Center Budget & Fund Management',
        'Payment Reports',
        'Expense Financial Reports',
        'Vendors',
        'Payroll',
        'Payroll Reports',
        'Center Wallet',
        'Asset Dashboard',
        'Domain Lab Equipment',
        'Asset Register',
        'Asset Allocation',
        'Asset Transfer',
        'Repair & Maintenance',
        'Stock Verification',
        'Asset Reports',
    ]);

    $this->get(FinanceDashboard::getUrl())->assertOk()->assertSee('Total Assigned Centers')->assertSee('Pending Payments')->assertSee('Total Pending Amount')->assertSee('Total Paid Amount')->assertSee('Center Wallet');
    $this->get(FinanceAssignedCenters::getUrl())->assertOk()->assertSee('Center A')->assertSee('Center B');
    $this->get(FinancePaymentReports::getUrl())->assertOk();
    $this->get(ExpenseClaimResource::getUrl('index'))->assertOk()->assertSee('Expenses')->assertSee('Pending Payments')->assertSee('Payment History')->assertDontSee('Center Wallet Settlement');
    $this->get(ExpenseClaimResource::getUrl('create'))->assertForbidden();
    $this->get(AttendanceResource::getUrl())->assertForbidden();
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();
    $this->get(OrgUserResource::getUrl('index'))->assertForbidden();

    $this->flushSession();
    $this->actingAs($coordinator)->get(FinanceDashboard::getUrl())->assertForbidden();
    $this->flushSession();
    $this->actingAs($org['admin'])->get(FinancePaymentReports::getUrl())->assertOk();
    $this->flushSession();
    $this->actingAs($org['director'])->get(FinancePaymentReports::getUrl())->assertOk();
});

it('records a director-approved payment once and refuses every other payment path', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    $coordinator = expenseCoordinator($org, 'finance-coord', 'Finance Coordinator');
    $finance = User::query()->create([
        'name' => 'Center Finance',
        'email' => 'center-finance@test.local',
        'login_id' => 'center-finance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $finance->financeCenters()->attach([$org['centerA']->id, $org['centerB']->id]);
    $outsider = User::query()->create([
        'name' => 'Other Finance',
        'email' => 'other-finance@test.local',
        'login_id' => 'other-finance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $outsider->financeCenters()->attach($org['centerB']->id);

    $created = $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated();
    $id = (int) $created->json('data.id');

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertStatus(422);
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertForbidden();
    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->not->toContain($id);

    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($coordinator, 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payment_status', 'unpaid')
        ->assertJsonPath('data.status_label', 'Approved – Pending Payment');

    expect(AppNotification::query()->where('user_id', $finance->id)->where('type', 'expense_pending_payment')->count())->toBe(1)
        ->and(AppNotification::query()->where('user_id', $finance->id)->where('type', 'expense_pending_payment')->first()?->data['route'] ?? null)->toBe('/finance/expenses/'.$id)
        ->and(AppNotification::query()->where('user_id', $outsider->id)->where('type', 'expense_pending_payment')->count())->toBe(0)
        ->and(AppNotification::query()->where('user_id', $org['admin']->id)->where('type', 'expense_pending_payment')->count())->toBe(0);

    expect(collect($this->actingAs($finance, 'sanctum')->getJson('/api/finance/expenses?status=pending')->assertOk()->json('data'))->pluck('id'))
        ->toContain($id);
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/finance/expenses/'.$id)
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'unpaid');

    $ledger = CenterWalletTransaction::query()->count();
    expect(app(\App\Services\Expenses\ExpenseClaimService::class)->canRecordPayment($org['admin'], \App\Models\ExpenseClaim::query()->findOrFail($id)))->toBeTrue();
    $this->actingAs($outsider, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertForbidden();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')
        ->assertForbidden();
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 100,
            'payment_mode' => 'upi',
            'reference_number' => 'UTR-WRONG',
            'paid_on' => '2026-12-17',
        ])
        ->assertStatus(422);
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'upi',
            'paid_on' => '2026-12-17',
        ])
        ->assertStatus(422);

    $proof = UploadedFile::fake()->image('proof.jpg');
    $this->actingAs($finance, 'sanctum')
        ->post('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'upi',
            'reference_number' => 'UTR-100',
            'paid_on' => '2026-12-17',
            'remarks' => 'Paid from finance',
            'attachment' => $proof,
        ])
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.payment.reference_number', 'UTR-100')
        ->assertJsonPath('data.payment.paid_by_name', 'Center Finance')
        ->assertJsonPath('data.payment.has_proof', true);

    $payment = ExpensePayment::query()->where('expense_claim_id', $id)->firstOrFail();
    expect($payment->paid_by_user_id)->toBe($finance->id)
        ->and((int) $payment->center_id)->toBe((int) $org['centerA']->id)
        ->and($payment->paid_at)->not->toBeNull()
        ->and((float) $payment->amount)->toBe(250.0)
        ->and(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger)
        ->and(ExpenseClaim::query()->findOrFail($id)->payment_status)->toBe(ExpensePaymentStatus::Paid);

    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/pay', [
            'amount' => 250,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $id)->count())->toBe(1)
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger);

    $userB = User::query()->where('login_id', '9000000002')->firstOrFail();
    $other = financeApprovedClaim($org, (int) $org['centerB']->id, (int) $org['empB']->id, (int) $userB->id, 'EXP-FIN-B', '80.00');
    $this->actingAs($outsider, 'sanctum')
        ->postJson('/api/director/expenses/'.$other->id.'/pay', [
            'amount' => 80,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertOk();
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($outsider, 'web')
        ->get(ExpenseClaimResource::getUrl('view', ['record' => $other->id]))
        ->assertOk()
        ->assertSee('Other Finance');

    $blocked = financeApprovedClaim($org, (int) $org['centerB']->id, (int) $org['empB']->id, (int) $userB->id, 'EXP-FIN-BLOCK', '40.00');
    $solo = User::query()->create([
        'name' => 'Solo Finance',
        'email' => 'solo-finance@test.local',
        'login_id' => 'solo-finance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $solo->financeCenters()->attach($org['centerA']->id);
    $this->actingAs($solo, 'sanctum')
        ->postJson('/api/director/expenses/'.$blocked->id.'/pay', [
            'amount' => 40,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertForbidden();
    $this->actingAs($solo, 'sanctum')
        ->getJson('/api/wallets/'.$org['centerB']->id)
        ->assertForbidden();
    $this->actingAs($solo, 'sanctum')
        ->postJson('/api/wallets/adjustments', [
            'center_id' => $org['centerA']->id,
            'amount' => 5,
        ])
        ->assertForbidden();
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($solo, 'web')->get(ExpenseClaimResource::getUrl('view', ['record' => $blocked->id]))->assertNotFound();

    $wallet = ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'scheme_id' => $org['centerA']->scheme_id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'EXP-FIN-WALLET',
        'status' => ExpenseClaimStatus::Approved,
        'payment_status' => ExpensePaymentStatus::SettledViaWallet,
        'payment_type' => ExpensePaymentType::Wallet,
        'current_level' => 3,
        'total_amount' => 15,
        'submitted_at' => now(),
        'final_approved_at' => now(),
    ]);
    $this->actingAs($finance, 'sanctum')
        ->postJson('/api/director/expenses/'.$wallet->id.'/pay', [
            'amount' => 15,
            'payment_mode' => 'cash',
            'paid_on' => '2026-12-17',
        ])
        ->assertStatus(422);
    expect(ExpensePayment::query()->where('expense_claim_id', $wallet->id)->exists())->toBeFalse()
        ->and(CenterWalletTransaction::query()->count())->toBe($ledger);

    $service = app(ExpenseClaimService::class);
    $stats = $service->financeDashboard($finance->fresh());
    expect($stats['assigned_centers'])->toBe(2)
        ->and($stats['paid_count'])->toBeGreaterThan(0)
        ->and($stats['centers'])->not->toBeEmpty();

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    Livewire::actingAs($finance)
        ->test(ListExpenseClaims::class)
        ->assertSee('Pending Payments')
        ->assertSee('Paid Payments')
        ->assertSee('Rejected')
        ->assertSee('Payment History');
    Livewire::actingAs($finance)
        ->test(ViewExpenseClaim::class, ['record' => $id])
        ->assertSee('UTR-100')
        ->assertSee('Center Finance')
        ->assertDontSee('Mark as Paid');

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($org['admin'], 'web')->get(FinancePaymentReports::getUrl())
        ->assertOk()
        ->assertSee('UTR-100')
        ->assertSee('Center Finance')
        ->assertSee('Center A');
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($org['director'], 'web')->get(FinancePaymentReports::getUrl())
        ->assertOk()
        ->assertSee('Other Finance');
});

it('keeps an approved expense pending and warns admin and director when no finance user is assigned', function () {
    $org = seedOrg();
    $org['centerA']->update(['primary_center_manager_id' => $org['centerManager']->id]);
    expenseCoordinator($org, 'warn-coord', 'Warn Coordinator');
    $inactive = User::query()->create([
        'name' => 'Inactive Finance',
        'email' => 'inactive-finance@test.local',
        'login_id' => 'inactive-finance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => false,
    ]);
    $inactive->financeCenters()->attach($org['centerA']->id);

    $id = (int) $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', expensePayload())
        ->assertCreated()
        ->json('data.id');
    $this->actingAs($org['centerManager'], 'sanctum')->postJson('/api/manager/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs(User::query()->where('login_id', 'warn-coord')->firstOrFail(), 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve')->assertOk();
    $this->actingAs($org['director'], 'sanctum')->postJson('/api/director/expenses/'.$id.'/approve')->assertOk()
        ->assertJsonPath('data.payment_status', 'unpaid');

    $claim = ExpenseClaim::query()->findOrFail($id);
    $service = app(ExpenseClaimService::class);
    expect($claim->payment_status)->toBe(ExpensePaymentStatus::Unpaid)
        ->and($service->centerNeedsFinanceAssignment($claim))->toBeTrue()
        ->and($service->missingFinanceAssignment($org['admin']))->toBeTrue()
        ->and($service->missingFinanceAssignment($org['director']))->toBeTrue()
        ->and(AppNotification::query()->where('user_id', $inactive->id)->where('type', 'expense_pending_payment')->count())->toBe(0)
        ->and(AppNotification::query()->where('user_id', $org['admin']->id)->where('type', 'expense_payment_unassigned')->count())->toBe(1)
        ->and(AppNotification::query()->where('user_id', $org['director']->id)->where('type', 'expense_payment_unassigned')->count())->toBe(1);

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($org['admin'], 'web')->get(ExpenseClaimResource::getUrl('view', ['record' => $id]))
        ->assertOk()
        ->assertSee('No active Finance Team user is assigned');
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $this->actingAs($org['director'], 'web')->get(FinancePaymentReports::getUrl())
        ->assertOk()
        ->assertSee('no active Finance Team user is assigned');
});
