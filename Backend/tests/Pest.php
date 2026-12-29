<?php

use App\Enums\UserRole;
use App\Filament\Resources\Centers\Pages\ListCenters;
use App\Models\Center;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\Scheme;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function seedOrg(): array
{
    $projectA = Scheme::create([
        'name' => 'Project A',
        'code' => 'PA',
        'is_active' => true,
        'scheme_version' => 'DDU-GKY 2.0',
        'commenced_on' => '2025-04-15',
        'project_type' => 'ddu_gky',
    ]);
    $projectB = Scheme::create(['name' => 'Project B', 'code' => 'PB', 'is_active' => true]);
    $centerA = Center::create(['scheme_id' => $projectA->id, 'name' => 'Center A', 'code' => 'CA', 'is_active' => true]);
    $centerB = Center::create(['scheme_id' => $projectB->id, 'name' => 'Center B', 'code' => 'CB', 'is_active' => true]);

    $admin = User::create([
        'name' => 'Admin',
        'email' => 'dir@test.local',
        'login_id' => 'admin',
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Admin->value,
        'is_active' => true,
    ]);

    $director = User::create([
        'name' => 'Director',
        'email' => 'fielddirector@test.local',
        'login_id' => 'fielddirector',
        'password' => Hash::make('Director@123'),
        'role' => UserRole::Director->value,
        'is_active' => true,
    ]);
    $director->directedCenters()->attach([$centerA->id, $centerB->id]);

    $projectHead = User::create([
        'name' => 'PH',
        'email' => 'ph@test.local',
        'login_id' => 'projecthead',
        'password' => Hash::make('ProjectHead@123'),
        'role' => UserRole::ProjectHead->value,
        'is_active' => true,
    ]);
    $projectHead->headedCenters()->attach($centerA->id);

    $centerManager = User::create([
        'name' => 'CM',
        'email' => 'cm@test.local',
        'login_id' => 'centermgr',
        'password' => Hash::make('CenterMgr@123'),
        'role' => UserRole::CenterManager->value,
        'is_active' => true,
    ]);
    $centerManager->managedCenters()->attach($centerA->id);

    $empA = Employee::create([
        'center_id' => $centerA->id,
        'full_name' => 'Emp A',
        'mobile' => '9000000001',
        'salary_type' => 'salaried',
        'status' => true,
    ]);
    $userA = User::create([
        'employee_id' => $empA->id,
        'name' => 'Emp A',
        'email' => 'empa@test.local',
        'login_id' => '9000000001',
        'password' => Hash::make('Employee@123'),
        'role' => UserRole::Employee->value,
        'is_active' => true,
    ]);

    $empB = Employee::create([
        'center_id' => $centerB->id,
        'full_name' => 'Emp B',
        'mobile' => '9000000002',
        'salary_type' => 'salaried',
        'status' => true,
    ]);
    User::create([
        'employee_id' => $empB->id,
        'name' => 'Emp B',
        'email' => 'empb@test.local',
        'login_id' => '9000000002',
        'password' => Hash::make('Employee@123'),
        'role' => UserRole::Employee->value,
        'is_active' => true,
    ]);

    return compact('admin', 'director', 'projectHead', 'centerManager', 'empA', 'empB', 'userA', 'centerA', 'centerB', 'projectA', 'projectB');
}

function seedEmployeeBank($actor, $employee): void
{
    app(\App\Services\Payroll\PayrollService::class)->saveBank($actor, $employee, [
        'center_id' => $employee->center_id,
        'account_holder_name' => $employee->full_name,
        'bank_name' => 'Test Bank',
        'account_number' => '1234567890'.$employee->id,
        'confirm_account_number' => '1234567890'.$employee->id,
        'ifsc_code' => 'HDFC0001234',
        'branch_name' => 'Main Branch',
        'account_type' => 'savings',
    ]);
}

function expenseCoordinator(array $org, string $login, string $name = 'Coordinator'): User
{
    $coordinator = User::query()->create([
        'name' => $name,
        'email' => $login.'@test.local',
        'login_id' => $login,
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    return $coordinator;
}

function expensePayload(bool $submit = true, bool $centerManager = false): array
{
    $payload = [
        'action' => $submit ? 'submit' : 'draft',
        'items' => json_encode([[
            'expense_date' => '2026-11-20',
            'type' => 'food',
            'amount' => 250,
            'description' => 'Field lunch',
            'travel_from' => 'Center',
            'travel_to' => 'Village',
            'travel_km' => 12,
        ]]),
        'receipts' => [
            UploadedFile::fake()->image('receipt.jpg'),
        ],
    ];

    if ($centerManager) {
        $payload['payment_type'] = 'wallet';
        $decoded = json_decode($payload['items'], true, 512, JSON_THROW_ON_ERROR);
        foreach ($decoded as &$row) {
            $row['type'] = 'office_expenses';
            $row['expense_classification'] = 'operating';
        }
        $payload['items'] = json_encode($decoded, JSON_THROW_ON_ERROR);
    }

    return $payload;
}

function financePayer(int $claimId): User
{
    $claim = ExpenseClaim::query()->findOrFail($claimId);
    $suffix = $claimId.'-'.substr(uniqid(), -6);
    $user = User::query()->create([
        'name' => 'Finance '.$claimId,
        'email' => 'finance-'.$suffix.'@test.local',
        'login_id' => 'fin'.$suffix,
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
        'must_change_password' => false,
    ]);
    $user->financeCenters()->attach($claim->center_id);

    return $user;
}

/**
 * @param  Testable<covariant \Livewire\Component>  $test
 * @param  array<string, mixed>  $fields
 * @return Testable<covariant \Livewire\Component>
 */
function submitFilamentCreateOption(Testable $test, string $schemaComponent, array $fields, int $mountedIndex = 0): Testable
{
    $test->mountAction(TestAction::make('createOption')->schemaComponent($schemaComponent));

    if ($mountedIndex === 0) {
        $mountedIndex = max(0, count($test->instance()->mountedActions) - 1);
    }

    foreach ($fields as $key => $value) {
        $test->set("mountedActions.{$mountedIndex}.data.{$key}", $value);
    }

    return $test->callMountedAction()->assertHasNoActionErrors();
}

/**
 * @param  list<int|string>  $managerIds
 */
function htmlDoesNotShowCenterB(string $html): bool
{
    $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5);

    return preg_match('/Center B(?!udget)/u', $decoded) !== 1;
}

function assignManagersViaListModal(User $actor, Center $center, array $managerIds): Testable
{
    return Livewire::actingAs($actor)
        ->test(ListCenters::class)
        ->mountAction(TestAction::make('assignManager')->table($center))
        ->set(
            'mountedActions.0.data.centerManagers',
            array_map(strval(...), $managerIds),
        )
        ->callMountedAction()
        ->assertHasNoFormErrors();
}
