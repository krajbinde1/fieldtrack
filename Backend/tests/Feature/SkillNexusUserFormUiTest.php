<?php

use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\OrgUsers\Pages\CreateOrgUser;
use App\Filament\Resources\OrgUsers\Pages\EditOrgUser;
use App\Filament\Support\SalaryFormFields;
use App\Models\User;
use Livewire\Livewire;

it('renders the admin create and edit user pages with the shared form sections', function () {
    $org = seedOrg();

    $this->actingAs($org['admin'])
        ->get('/admin/users/create')
        ->assertOk()
        ->assertSee('Create New User')
        ->assertSee('Add a new team member to SkillNexus ERP')
        ->assertSee('Personal Information')
        ->assertSee('Login & Access Information')
        ->assertSee('Salary & Payroll Information')
        ->assertSee('Create User')
        ->assertSee('Create & Add Another')
        ->assertSee('SkillNexus ERP')
        ->assertSee('Everything in One Ecosystem');

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->assertSee('Full Name')
        ->assertSee('Email Address')
        ->assertSee('Active Account')
        ->assertSee('Must Change Password')
        ->assertSee('Salaried')
        ->assertSee('Non-Salaried')
        ->assertSet('data.salary_type', null)
        ->assertSet('data.password', null)
        ->assertSet('data.login_id', null);

    $this->actingAs($org['admin'])
        ->get('/admin/users/'.$org['projectHead']->id.'/edit')
        ->assertOk()
        ->assertSee('Edit User')
        ->assertSee('Update team member information')
        ->assertSee('Save Changes');

    Livewire::actingAs($org['admin'])
        ->test(EditOrgUser::class, ['record' => $org['projectHead']->id])
        ->assertSet('data.password', null)
        ->assertDontSee($org['projectHead']->getRawOriginal('password'));
});

it('renders the center manager create and edit user pages with the same sections', function () {
    $org = seedOrg();

    $this->actingAs($org['centerManager'])
        ->get('/admin/center-users/create')
        ->assertOk()
        ->assertSee('Create New User')
        ->assertSee('Personal Information')
        ->assertSee('Login & Access Information')
        ->assertSee('Salary & Payroll Information')
        ->assertSee('Mobile Number');

    Livewire::actingAs($org['centerManager'])
        ->test(CreateEmployee::class)
        ->assertSee('Full Name')
        ->assertSee('Active Account')
        ->assertSee('Salaried')
        ->assertSee('Non-Salaried')
        ->assertSet('data.salary_type', null)
        ->assertDontSee('Monthly Gross Salary');

    $this->actingAs($org['centerManager'])
        ->get('/admin/center-users/'.$org['empA']->id.'/edit')
        ->assertOk()
        ->assertSee('Edit User')
        ->assertSee('Save Changes');

    Livewire::actingAs($org['centerManager'])
        ->test(EditEmployee::class, ['record' => $org['empA']->id])
        ->assertSee('Salary revision history')
        ->assertDontSee('Monthly Gross Salary');
});

it('shows salaried payroll fields to an admin after salaried is selected', function () {
    $org = seedOrg();

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->set('data.salary_type', 'salaried')
        ->assertSee('Monthly Gross Salary')
        ->assertSee('Salary Effective Date')
        ->assertSee('Fixed Salary Deductions')
        ->assertSee('Monthly Net Salary');
});

it('keeps center managers from configuring salary amounts on the user form', function () {
    $org = seedOrg();

    Livewire::actingAs($org['centerManager'])
        ->test(CreateEmployee::class)
        ->set('data.staff_role', CenterStaffRole::Mobilizer->value)
        ->set('data.salary_type', 'salaried')
        ->assertSee('flagged for salary review')
        ->assertDontSee('Monthly Gross Salary');
});

it('formats monthly net salary with indian currency grouping', function () {
    expect(SalaryFormFields::inr('125000.5'))->toBe('₹1,25,000.50')
        ->and(SalaryFormFields::inr('0'))->toBe('₹0.00');
});

it('blocks a center manager from opening another center user edit page', function () {
    $org = seedOrg();

    $this->actingAs($org['centerManager'])
        ->get('/admin/center-users/'.$org['empB']->id.'/edit')
        ->assertNotFound();
});

it('does not copy the signed-in admin login into a new user form', function () {
    $org = seedOrg();
    $admin = User::query()->where('login_id', 'admin')->first() ?? $org['admin'];

    Livewire::actingAs($org['admin'])
        ->test(CreateOrgUser::class)
        ->assertSet('data.email', null)
        ->assertSet('data.login_id', null)
        ->assertSet('data.password', null)
        ->assertNotSet('data.login_id', $admin->login_id);
});
