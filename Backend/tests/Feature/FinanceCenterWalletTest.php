<?php

use App\Enums\UserRole;
use App\Filament\Pages\AddCenterWalletFunds;
use App\Filament\Pages\CenterWalletLedger;
use App\Filament\Pages\CenterWalletOverview;
use App\Models\User;
use App\Services\Wallets\WalletService;
use Illuminate\Support\Facades\Hash;

function financeWalletUser(array $org, array $centerIds, string $login = 'finance-wallet'): User
{
    $user = User::query()->create([
        'name' => 'Finance Wallet',
        'email' => $login.'@test.local',
        'login_id' => $login,
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($centerIds);

    return $user;
}

it('shows finance only assigned center wallets with the shared ledger balances', function () {
    $org = seedOrg();
    $finance = financeWalletUser($org, [$org['centerA']->id]);

    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '5000.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-FIN-WALLET',
        'idempotency_key' => 'finance-wallet-a',
    ])->assertCreated();
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerB']->id,
        'amount' => '2500.00',
        'payment_date' => '2026-12-10',
        'payment_mode' => 'bank_transfer',
        'payment_reference' => 'UTR-FIN-OTHER',
        'idempotency_key' => 'finance-wallet-b',
    ])->assertCreated();

    $wallets = app(WalletService::class);
    $summaryA = $wallets->summary($wallets->ensureForCenter((int) $org['centerA']->id));
    $ledgerA = $wallets->ledger($finance, (int) $org['centerA']->id, [
        'from' => '2026-04-01',
        'to' => '2027-03-31',
        'paginate' => false,
    ]);

    expect($summaryA['opening_balance'])->toBe('0.00')
        ->and($summaryA['total_credit'])->toBe('5000.00')
        ->and($summaryA['total_debit'])->toBe('0.00')
        ->and($summaryA['available_balance'])->toBe('5000.00')
        ->and($ledgerA['opening_balance'])->toBe('0.00')
        ->and($ledgerA['total_credit'])->toBe('5000.00')
        ->and($ledgerA['total_debit'])->toBe('0.00')
        ->and($ledgerA['closing_balance'])->toBe('5000.00');

    $list = $this->actingAs($finance, 'sanctum')
        ->getJson('/api/wallets')
        ->assertOk()
        ->json('data.wallets');
    expect(collect($list)->pluck('center_id')->all())->toBe([(int) $org['centerA']->id])
        ->and($list[0]['opening_balance'])->toBe('0.00')
        ->and($list[0]['total_credit'])->toBe('5000.00')
        ->and($list[0]['total_debit'])->toBe('0.00')
        ->and($list[0]['available_balance'])->toBe('5000.00');

    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/wallets/'.$org['centerA']->id)
        ->assertOk()
        ->assertJsonPath('data.opening_balance', '0.00')
        ->assertJsonPath('data.total_credit', '5000.00')
        ->assertJsonPath('data.total_debit', '0.00')
        ->assertJsonPath('data.available_balance', '5000.00');
    $this->actingAs($finance, 'sanctum')
        ->getJson('/api/wallets/'.$org['centerA']->id.'/ledger')
        ->assertOk()
        ->assertJsonPath('data.total_credit', '5000.00')
        ->assertJsonPath('data.closing_balance', '5000.00');
    $this->actingAs($finance, 'sanctum')
        ->get('/api/wallets/'.$org['centerA']->id.'/ledger.pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($finance, 'sanctum')->getJson('/api/wallets/'.$org['centerB']->id)->assertForbidden();
    $this->actingAs($finance, 'sanctum')->getJson('/api/wallets/'.$org['centerB']->id.'/ledger')->assertForbidden();
    $this->actingAs($finance, 'sanctum')->get('/api/wallets/'.$org['centerB']->id.'/ledger.pdf')->assertForbidden();
    $this->actingAs($finance, 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '100.00',
        'payment_date' => '2026-12-11',
        'payment_mode' => 'cash',
        'idempotency_key' => 'finance-wallet-blocked',
    ])->assertForbidden();

    $this->flushSession();
    $this->actingAs($finance, 'web');
    $walletOverview = $this->get(CenterWalletOverview::getUrl())
        ->assertOk()
        ->assertSee('Center A')
        ->assertSee('Opening Balance')
        ->assertSee('Total Credit')
        ->assertSee('Total Debit')
        ->assertSee('Available Balance')
        ->assertSee('₹5,000.00');
    expect(htmlDoesNotShowCenterB($walletOverview->getContent()))->toBeTrue();
    $this->get(CenterWalletLedger::getUrl().'?center='.$org['centerA']->id.'&from=2026-04-01&to=2027-03-31')
        ->assertOk()
        ->assertSeeInOrder(['Claim', 'Center', 'Expense Type', 'Category', 'Date', 'Description', 'Credit Amount (₹)', 'Debit Amount (₹)', 'Running Balance (₹)'])
        ->assertSee('Opening Balance')
        ->assertSee('Total Credit')
        ->assertSee('Total Debit')
        ->assertSee('Available Balance')
        ->assertSee('UTR-FIN-WALLET')
        ->assertSee('Download PDF');
    $this->get(route('admin.wallet-ledger.pdf', ['center' => $org['centerA']->id, 'from' => '2026-04-01', 'to' => '2027-03-31']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->get(CenterWalletLedger::getUrl().'?center='.$org['centerB']->id)->assertForbidden();
    $this->get(route('admin.wallet-ledger.pdf', ['center' => $org['centerB']->id]))->assertForbidden();
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();
});

it('keeps admin director coordinator and center manager wallet access after finance is added', function () {
    $org = seedOrg();
    $coordinator = User::query()->create([
        'name' => 'Wallet Finance Coordinator',
        'email' => 'wallet-finance-coord@test.local',
        'login_id' => 'wallet-finance-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    foreach ([$org['admin'], $org['director'], $coordinator, $org['centerManager']] as $user) {
        $this->flushSession();
        $this->actingAs($user, 'web')
            ->get(CenterWalletOverview::getUrl())
            ->assertOk()
            ->assertSee('Center Wallet');
        $this->get(CenterWalletLedger::getUrl())->assertOk();
    }
});
