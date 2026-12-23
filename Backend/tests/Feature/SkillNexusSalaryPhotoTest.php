<?php

use App\Enums\SalaryType;
use App\Filament\Pages\HolidayMaster;
use App\Models\Employee;
use App\Models\HolidayMaster as HolidayMasterRecord;
use App\Models\User;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollService;
use App\Services\Payroll\SalaryStructureForm;
use App\Services\ProfilePhotoPersister;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

it('applies salary type on employee create and flags center manager salaried users for review', function () {
    $org = seedOrg();

    $org['empA']->update(['salary_type' => null, 'salary_review_required' => false]);

    app(SalaryStructureForm::class)->apply($org['centerManager'], $org['empA'], [
        'salary_type' => SalaryType::Salaried->value,
        'monthly_gross' => '25000',
        'effective_from' => now()->toDateString(),
        'revision_reason' => 'Initial',
        'fixed_deductions' => [],
    ], true);

    expect($org['empA']->fresh()->salary_type)->toBe(SalaryType::Salaried->value)
        ->and($org['empA']->fresh()->salary_review_required)->toBeTrue();
});

it('stores and removes profile photos through the persister', function () {
    $org = seedOrg();
    $file = UploadedFile::fake()->image('avatar.jpg', 600, 400);

    app(ProfilePhotoPersister::class)->applyUploadToEmployee($org['empA'], $file);
    $path = $org['empA']->fresh()->profile_photo_path;
    expect($path)->not->toBeNull();
    Storage::disk('public')->assertExists($path);

    app(ProfilePhotoPersister::class)->removeFromEmployee($org['empA']->fresh());
    expect($org['empA']->fresh()->profile_photo_path)->toBeNull();
});

it('lets an admin maintain the holiday master', function () {
    $org = seedOrg();

    Livewire::actingAs($org['admin'])
        ->test(HolidayMaster::class)
        ->set('name', 'Republic Day')
        ->set('holidayDate', '2026-01-26')
        ->set('scope', 'organization')
        ->call('save')
        ->assertSet('error', null);

    expect(HolidayMasterRecord::query()->whereDate('holiday_date', '2026-01-26')->exists())->toBeTrue();
});

it('excludes non-salaried employees from payroll preparation', function () {
    $org = seedOrg();
    $org['empA']->update(['salary_type' => SalaryType::NonSalaried->value, 'joining_date' => '2026-01-01']);
    $org['empB']->update(['salary_type' => SalaryType::Salaried->value, 'joining_date' => '2026-01-01', 'center_id' => $org['centerA']->id]);

    app(PayrollService::class)->saveSalary($org['director'], $org['empB'], [
        'center_id' => $org['centerA']->id,
        'monthly_gross' => '20000',
        'effective_from' => '2026-03-01',
        'revision_reason' => 'Initial salary',
    ]);

    Carbon::setTestNow('2026-03-20');
    $run = app(PayrollService::class)->preparePeriod($org['centerManager'], $org['centerA']->id, 2026, 3);
    expect($run->totals['eligible_employees'] ?? null)->toBe(1);
    Carbon::setTestNow();
});

it('subtracts fixed monthly deductions in the payroll calculator', function () {
    $input = payrollInput(2026, 3);
    $input['structures'][0]['fixed_deductions'] = [
        ['type' => 'Loan', 'reason' => 'Staff loan', 'amount' => '1500.00'],
    ];
    $result = app(PayrollCalculator::class)->calculate($input);

    expect($result['fixed_deductions'])->toBe('1500.00')
        ->and($result['net_payable'])->toBe(Money::sub('31000.00', '1500.00'));
});