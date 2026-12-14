<?php

use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\OrgUsers\Pages\ListOrgUsers;
use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use App\Services\TeamCenterDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function directoryCoordinator(array $org, array $centerIds, string $name = 'Rameshwar Surung'): User
{
    $coordinator = User::query()->create([
        'name' => $name,
        'email' => 'rameshwar-'.count($centerIds).'@test.local',
        'login_id' => 'rameshwar'.count($centerIds).$org['centerA']->id,
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $coordinator->coordinatedCenters()->attach($centerIds);

    return $coordinator;
}

it('shows an assigned center manager on the coordinator team list without creating another account', function () {
    $org = seedOrg();
    $org['centerA']->update(['name' => 'DDUGKY_PARAMJOB_NANDED 210']);
    $org['centerManager']->update([
        'name' => 'Kuldip Thoke',
        'login_id' => '9876501234',
        'email' => 'kuldip@test.local',
    ]);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id]);
    $password = $org['centerManager']->fresh()->getRawOriginal('password');
    $userCount = User::query()->count();

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->assertSee('DDUGKY_PARAMJOB_NANDED 210')
        ->assertSee('Project A')
        ->assertSee('Kuldip Thoke')
        ->assertSee('Center Manager')
        ->assertDontSee('Emp A')
        ->assertDontSee('Center B')
        ->assertDontSee('Emp B')
        ->call('setTeamCenterOpen', $org['centerA']->id, true)
        ->assertSee('Kuldip Thoke')
        ->assertSee('Emp A')
        ->assertSee('9876501234')
        ->assertSee('kuldip@test.local')
        ->assertSee('9000000001')
        ->assertSee('Add Team Member')
        ->assertSee('center_id='.$org['centerA']->id)
        ->assertDontSee('Emp B');

    expect(User::query()->count())->toBe($userCount)
        ->and($org['centerManager']->fresh()->getRawOriginal('password'))->toBe($password)
        ->and($org['centerManager']->fresh()->login_id)->toBe('9876501234')
        ->and($org['centerA']->centerManagers()->whereKey($org['centerManager']->id)->exists())->toBeTrue();
});

it('uses the primary center manager when the assignment row is missing and does not rewrite it', function () {
    $org = seedOrg();
    $org['centerA']->centerManagers()->detach();
    $org['centerA']->forceFill(['primary_center_manager_id' => $org['centerManager']->id])->save();
    $org['centerManager']->update(['name' => 'Kuldip Thoke']);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id]);

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->assertSee('Kuldip Thoke');

    expect($org['centerA']->fresh()->centerManagers()->count())->toBe(0)
        ->and((int) $org['centerA']->fresh()->primary_center_manager_id)->toBe($org['centerManager']->id)
        ->and(User::query()->where('name', 'Kuldip Thoke')->count())->toBe(1);
});

it('lists one manager when the pivot and primary assignment are the same user', function () {
    $org = seedOrg();
    $org['centerA']->forceFill(['primary_center_manager_id' => $org['centerManager']->id])->save();
    $org['centerManager']->update(['name' => 'Kuldip Thoke']);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id]);

    $html = Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->html();

    expect(substr_count($html, 'Kuldip Thoke'))->toBe(1);
});

it('keeps centers collapsed, expands only the selected center, and can expand or collapse all', function () {
    $org = seedOrg();
    $coordinator = directoryCoordinator($org, [$org['centerA']->id, $org['centerB']->id]);

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->assertSee('Center A')
        ->assertSee('Center B')
        ->assertDontSee('Emp A')
        ->assertDontSee('Emp B')
        ->call('setTeamCenterOpen', $org['centerA']->id, true)
        ->assertSee('Emp A')
        ->assertDontSee('Emp B')
        ->call('expandAllTeams')
        ->assertSee('Emp A')
        ->assertSee('Emp B')
        ->call('collapseAllTeams')
        ->assertDontSee('Emp A')
        ->assertDontSee('Emp B')
        ->set('teamSearch', 'Emp B')
        ->assertSee('Emp B')
        ->assertDontSee('Emp A');
});

it('shows an empty assigned center and filters by role and status', function () {
    $org = seedOrg();
    $empty = Center::query()->create([
        'scheme_id' => $org['projectA']->id,
        'name' => 'Empty Center',
        'code' => 'EC',
        'is_active' => true,
    ]);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id, $empty->id]);
    $org['empA']->update(['staff_role' => CenterStaffRole::Trainer->value, 'status' => false]);

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->assertSee('Empty Center')
        ->assertSee('Not assigned')
        ->set('teamRole', CenterStaffRole::Trainer->value)
        ->assertSee('Emp A')
        ->assertDontSee('Not assigned')
        ->set('teamRole', '')
        ->set('teamStatus', 'active')
        ->assertSee('CM')
        ->assertDontSee('Emp A');
});

it('shows a person under every assigned center without duplicating the account', function () {
    $org = seedOrg();
    $org['empA']->assignCenter($org['centerB']->id);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id, $org['centerB']->id]);
    $users = User::query()->count();

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->call('expandAllTeams')
        ->assertSee('Center A')
        ->assertSee('Center B')
        ->assertSee('Emp A');

    $groups = app(TeamCenterDirectory::class)->grouped($coordinator);
    $copies = 0;
    foreach ($groups as $group) {
        $copies += $group['employees']->where('id', $org['empA']->id)->count();
    }

    expect($copies)->toBe(2)
        ->and(Employee::query()->where('mobile', '9000000001')->count())->toBe(1)
        ->and(User::query()->count())->toBe($users);
});

it('lets admin and director see authorized centers and hides centers outside a director assignment', function () {
    $org = seedOrg();
    $org['centerManager']->update(['name' => 'Kuldip Thoke']);
    $org['director']->directedCenters()->sync([$org['centerA']->id]);

    Livewire::actingAs($org['admin'])
        ->test(ListOrgUsers::class)
        ->assertSee('Center A')
        ->assertSee('Center B')
        ->assertSee('Kuldip Thoke')
        ->call('expandAllTeams')
        ->assertSee('Emp A')
        ->assertSee('Emp B')
        ->assertDontSee('Add Team Member');

    Livewire::actingAs($org['director'])
        ->test(ListOrgUsers::class)
        ->assertSee('Center A')
        ->assertSee('Kuldip Thoke')
        ->assertDontSee('Center B')
        ->call('expandAllTeams')
        ->assertSee('Emp A')
        ->assertDontSee('Emp B')
        ->call('setTeamCenterOpen', $org['centerB']->id, true)
        ->assertForbidden();
});

it('limits a center manager to employees of assigned centers', function () {
    $org = seedOrg();

    Livewire::actingAs($org['centerManager'])
        ->test(ListEmployees::class)
        ->assertSee('Center A')
        ->assertDontSee('Center B')
        ->assertDontSee('Emp B')
        ->call('setTeamCenterOpen', $org['centerA']->id, true)
        ->assertSee('Emp A')
        ->assertSee('Add Team Member')
        ->call('setTeamCenterOpen', $org['centerB']->id, true)
        ->assertForbidden();
});

it('preselects the center from Add Team Member and ignores an unauthorized center', function () {
    $org = seedOrg();
    $coordinator = directoryCoordinator($org, [$org['centerA']->id, $org['centerB']->id], 'Wide Coordinator');

    Livewire::withQueryParams(['center_id' => $org['centerB']->id])
        ->actingAs($coordinator)
        ->test(CreateEmployee::class)
        ->assertFormSet(['center_id' => $org['centerB']->id]);

    $narrow = directoryCoordinator($org, [$org['centerA']->id], 'Narrow Coordinator');

    Livewire::withQueryParams(['center_id' => $org['centerB']->id])
        ->actingAs($narrow)
        ->test(CreateEmployee::class)
        ->assertFormSet(['center_id' => $org['centerA']->id]);
});

it('does not add a query per employee when loading center teams', function () {
    $org = seedOrg();
    $coordinator = directoryCoordinator($org, [$org['centerA']->id, $org['centerB']->id]);
    $this->actingAs($coordinator);

    $count = function () use ($coordinator): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(TeamCenterDirectory::class)->grouped($coordinator);

        return count(DB::getQueryLog());
    };

    $before = $count();
    foreach (range(1, 4) as $index) {
        Employee::query()->create([
            'center_id' => $org['centerA']->id,
            'full_name' => 'Extra '.$index,
            'mobile' => '900000010'.$index,
            'status' => true,
            'staff_role' => CenterStaffRole::Mobilizer->value,
        ]);
    }

    expect($count())->toBe($before);
});

it('shows a primary-only center manager in the hierarchy', function () {
    $org = seedOrg();
    $org['centerA']->centerManagers()->detach();
    $org['centerA']->forceFill(['primary_center_manager_id' => $org['centerManager']->id])->save();
    $org['centerManager']->update(['name' => 'Kuldip Thoke']);
    $coordinator = directoryCoordinator($org, [$org['centerA']->id]);

    Livewire::actingAs($coordinator)
        ->test(ListEmployees::class)
        ->call('setLayout', 'hierarchy')
        ->assertSee('Center A')
        ->assertSee('Kuldip Thoke')
        ->assertSee('Center Manager')
        ->assertSee('Emp A')
        ->assertDontSee('Center B');
});
