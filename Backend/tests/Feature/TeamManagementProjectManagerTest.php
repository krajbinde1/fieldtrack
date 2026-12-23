<?php

use App\Enums\UserRole;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Resources\OrgUsers\Pages\CreateOrgUser;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Filament\Resources\OrgUsers\Pages\ListOrgUsers;
use App\Filament\Resources\ProjectHeads\ProjectHeadResource;
use App\Models\User;
use App\Services\OrganizationAccessService;
use Filament\Navigation\NavigationManager;
use Livewire\Livewire;

function teamNavGroups(): array
{
    app()->forgetInstance(NavigationManager::class);

    $groups = [];
    foreach (filament()->getNavigation() as $group) {
        $labels = [];
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
        if ($labels === []) {
            continue;
        }
        $groups[$group->getLabel() ?? ''] = $labels;
    }

    return $groups;
}

it('creates and edits a project manager with multiple centers from team management', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin/users')
        ->assertOk()
        ->assertSee('PH')
        ->assertSee('Project Manager');

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->assertSee('Project Manager')
        ->set('data.role', UserRole::ProjectHead->value)
        ->set('data.name', 'Multi Center PM')
        ->set('data.login_id', 'multipm')
        ->set('data.email', 'multipm@test.local')
        ->set('data.password', 'ProjectHead@123')
        ->set('data.headedCenters', [(string) $org['centerA']->id, (string) $org['centerB']->id])
        ->set('data.is_active', true)
        ->set('data.must_change_password', false)
        ->call('create')
        ->assertHasNoFormErrors();

    $created = User::query()->where('login_id', 'multipm')->first();
    expect($created)->not->toBeNull()
        ->and($created->role)->toBe(UserRole::ProjectHead->value)
        ->and($created->headedCenters()->pluck('centers.id')->all())
        ->toEqualCanonicalizing([$org['centerA']->id, $org['centerB']->id]);

    Livewire::actingAs($org['admin'])
        ->test(EditOrgUser::class, ['record' => $created->id])
        ->set('data.headedCenters', [(string) $org['centerA']->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created->fresh()->headedCenters()->pluck('centers.id')->all())->toBe([$org['centerA']->id]);

    Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->assertSee('Multi Center PM')
        ->filterTable('role', UserRole::ProjectHead->value)
        ->assertCanSeeTableRecords([$created, $org['projectHead']])
        ->assertCanNotSeeTableRecords([$org['centerManager'], $org['director']]);
});

it('keeps existing project manager accounts and redirects the old project manager pages', function () {
    $org = seedOrg();
    $existing = $org['projectHead'];

    expect($existing->role)->toBe(UserRole::ProjectHead->value)
        ->and($existing->headedCenters()->pluck('centers.id')->all())->toBe([$org['centerA']->id])
        ->and(ProjectHeadResource::shouldRegisterNavigation())->toBeFalse()
        ->and(app(OrganizationAccessService::class)->visibleCenterIds($existing))->toBe([$org['centerA']->id]);

    $this->postJson('/api/login', [
        'login_id' => 'projecthead',
        'password' => 'ProjectHead@123',
        'device_id' => 'device-existing-pm',
    ])->assertOk()->assertJsonPath('user.role', UserRole::ProjectHead->value);

    $this->flushSession();
    $this->actingAs($org['admin'])
        ->get('/admin/project-heads')
        ->assertRedirect('/admin/users');

    $this->actingAs($org['admin'])
        ->get('/admin/project-heads/create')
        ->assertRedirect('/admin/users/create');

    $this->actingAs($org['admin'])
        ->get('/admin/project-heads/'.$existing->id.'/edit')
        ->assertRedirect('/admin/users/'.$existing->id.'/edit');
});

it('prevents a director from assigning a project manager outside assigned centers', function () {
    $org = seedOrg();
    $org['director']->directedCenters()->sync([$org['centerA']->id]);

    Livewire::actingAs($org['director'])
        ->test(EditOrgUser::class, ['record' => $org['projectHead']->id])
        ->set('data.headedCenters', [(string) $org['centerA']->id, (string) $org['centerB']->id])
        ->call('save')
        ->assertHasFormErrors(['headedCenters.1']);

    expect($org['projectHead']->fresh()->headedCenters()->pluck('centers.id')->all())->toBe([$org['centerA']->id]);

    Livewire::actingAs($org['director'])
        ->test(EditOrgUser::class, ['record' => $org['projectHead']->id])
        ->set('data.headedCenters', [(string) $org['centerA']->id])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->actingAs($org['centerManager'])
        ->get('/admin/users/'.$org['projectHead']->id.'/edit')
        ->assertNotFound();
});

it('shows the merged finance and expenses group in the requested order', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])->get('/admin')->assertOk()
        ->assertSee('Finance & Expenses')
        ->assertDontSee('Project Managers')
        ->assertSee('Welcome back, Administrator');

    $groups = teamNavGroups();

    expect($groups['People'] ?? [])->toBe(['Team Management'])
        ->and($groups['Finance & Expenses'] ?? [])->toBe([
            'Expenses',
            'Expense Financial Reports',
            'Payment Reports',
            'Vendors',
            'Expense Categories',
        ])
        ->and($groups['Center Wallets'] ?? [])->toBe(['Center Wallet'])
        ->and($groups['Payroll Management'] ?? [])->toBe(['Payroll', 'Payroll Reports'])
        ->and($groups['System'] ?? [])->toBe([
            'App Update Settings',
            'Device Management',
            'Holiday Master',
            'Account Deletion Requests',
        ])
        ->and(array_key_exists('Finance', $groups))->toBeFalse()
        ->and(array_key_exists('Expenses', $groups))->toBeFalse()
        ->and(OrgUserResource::getNavigationLabel())->toBe('Team Management');
});
