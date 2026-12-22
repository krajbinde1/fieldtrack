<?php

use App\Enums\UserRole;
use App\Filament\Resources\Centers\Pages\EditCenter;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('allows two active center managers on the same center', function () {
    $org = seedOrg();
    $second = User::create([
        'name' => 'Second Manager',
        'email' => 'cm2@test.local',
        'login_id' => 'cm2',
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);
    $org['centerA']->centerManagers()->syncWithoutDetaching([
        $org['centerManager']->id,
        $second->id,
    ]);

    expect($org['centerA']->centerManagers()->where('users.is_active', true)->count())->toBe(2);

    $this->actingAs($org['centerManager'], 'sanctum')->getJson('/api/wallets/'.(int) $org['centerA']->id)->assertOk();
    $this->actingAs($second, 'sanctum')->getJson('/api/wallets/'.(int) $org['centerA']->id)->assertOk();
});

it('persists multiple managers from the center edit form', function () {
    $org = seedOrg();
    $second = User::create([
        'name' => 'Second Manager',
        'email' => 'cm2form@test.local',
        'login_id' => 'cm2form',
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);

    $org['centerA']->centerManagers()->sync([$org['centerManager']->id]);

    Livewire::actingAs($org['admin'])
        ->test(EditCenter::class, ['record' => $org['centerA']->getKey()])
        ->set('data.centerManagers', [
            (string) $org['centerManager']->id,
            (string) $second->id,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($org['centerA']->fresh()->centerManagers()->pluck('users.id')->all())
        ->toEqualCanonicalizing([$org['centerManager']->id, $second->id]);
});