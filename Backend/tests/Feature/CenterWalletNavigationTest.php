<?php

use App\Enums\UserRole;
use App\Filament\Pages\AddCenterWalletFunds;
use App\Filament\Pages\CenterWalletLedger;
use App\Filament\Pages\CenterWalletOverview;
use App\Filament\Pages\CenterWalletReports;
use App\Filament\Pages\CenterWalletReturns;
use App\Filament\Pages\CenterWalletTransfers;
use App\Models\User;
use Filament\Navigation\NavigationManager;
use Illuminate\Support\Facades\Hash;

function walletNavigationLabels(): array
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

it('shows one Center Wallet sidebar item and keeps the existing wallet routes', function () {
    $org = seedOrg();

    $this->actingAs($org['admin']);

    $labels = walletNavigationLabels();

    expect($labels)->toContain('Center Wallet')
        ->and(array_count_values($labels)['Center Wallet'] ?? 0)->toBe(1)
        ->and($labels)->not->toContain('Wallet Overview', 'Add Funds', 'Fund Transfer History', 'Fund Returns', 'Wallet Ledger', 'Wallet Reports');

    foreach ([
        CenterWalletOverview::class,
        AddCenterWalletFunds::class,
        CenterWalletTransfers::class,
        CenterWalletReturns::class,
        CenterWalletLedger::class,
        CenterWalletReports::class,
    ] as $page) {
        $this->get($page::getUrl())->assertOk();
    }

    $this->get(CenterWalletOverview::getUrl())
        ->assertSee('Overview')
        ->assertSee('Add Funds')
        ->assertSee('Fund Transfer History')
        ->assertSee('Fund Returns')
        ->assertSee('Wallet Ledger')
        ->assertSee('Wallet Reports');

    $this->get(CenterWalletLedger::getUrl().'?center='.$org['centerA']->id)
        ->assertOk()
        ->assertSee('Wallet Ledger');
});

it('shows only the wallet tabs each role can already open', function () {
    $org = seedOrg();
    $coordinator = User::query()->create([
        'name' => 'Wallet Coordinator',
        'email' => 'wallet-nav-coord@test.local',
        'login_id' => 'wallet-nav-coord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    $this->actingAs($org['director']);
    expect(walletNavigationLabels())->toContain('Center Wallet');
    $this->get(CenterWalletOverview::getUrl())
        ->assertOk()
        ->assertSee('Wallet Reports')
        ->assertDontSee('Add Funds');
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();
    $this->get(CenterWalletReports::getUrl())->assertOk();

    $this->flushSession();
    $this->actingAs($coordinator);
    expect(walletNavigationLabels())->toContain('Center Wallet');
    $this->get(CenterWalletOverview::getUrl())
        ->assertOk()
        ->assertSee('Fund Returns')
        ->assertDontSee('Add Funds')
        ->assertDontSee('Wallet Reports');
    $this->get(CenterWalletReports::getUrl())->assertForbidden();
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();

    $this->flushSession();
    $this->actingAs($org['centerManager']);
    expect(walletNavigationLabels())->toContain('Center Wallet');
    $this->get(CenterWalletOverview::getUrl())
        ->assertOk()
        ->assertSee('Wallet Ledger')
        ->assertDontSee('Add Funds')
        ->assertDontSee('Wallet Reports');
    $this->get(CenterWalletLedger::getUrl())->assertOk();
    $this->get(CenterWalletReports::getUrl())->assertForbidden();
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();

    $this->flushSession();
    $this->actingAs($org['projectHead']);
    expect(CenterWalletOverview::canAccess())->toBeFalse()
        ->and(AddCenterWalletFunds::canAccess())->toBeFalse()
        ->and(walletNavigationLabels())->not->toContain('Center Wallet');
});

it('lets finance open the existing wallet overview and ledger without credit actions', function () {
    $org = seedOrg();
    $finance = User::query()->create([
        'name' => 'Wallet Finance',
        'email' => 'wallet-nav-finance@test.local',
        'login_id' => 'wallet-nav-finance',
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);
    $finance->financeCenters()->attach($org['centerA']->id);

    $this->actingAs($finance);
    expect(walletNavigationLabels())->toContain('Center Wallet')
        ->and(CenterWalletOverview::canAccess())->toBeTrue()
        ->and(CenterWalletLedger::canAccess())->toBeTrue()
        ->and(AddCenterWalletFunds::canAccess())->toBeFalse();
    $walletOverview = $this->get(CenterWalletOverview::getUrl())
        ->assertOk()
        ->assertSee('Wallet Ledger')
        ->assertSee('Opening Balance')
        ->assertSee('Total Credit')
        ->assertSee('Total Debit')
        ->assertSee('Available Balance')
        ->assertSee('Center A')
        ->assertDontSee('Add Funds')
        ->assertDontSee('Wallet Reports');
    expect(htmlDoesNotShowCenterB($walletOverview->getContent()))->toBeTrue();
    $this->get(CenterWalletLedger::getUrl().'?center='.$org['centerA']->id)->assertOk()->assertSee('Wallet Ledger');
    $this->get(AddCenterWalletFunds::getUrl())->assertForbidden();
    $this->get(CenterWalletReports::getUrl())->assertForbidden();
    $this->get(CenterWalletTransfers::getUrl())->assertForbidden();
    $this->get(CenterWalletReturns::getUrl())->assertForbidden();
});
