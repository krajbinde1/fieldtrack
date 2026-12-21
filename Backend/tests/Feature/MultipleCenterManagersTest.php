<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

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