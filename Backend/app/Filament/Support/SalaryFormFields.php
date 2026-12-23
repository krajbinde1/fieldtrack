<?php

namespace App\Filament\Support;

use App\Enums\SalaryType;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Models\User;
use App\Services\Payroll\SalaryStructureForm;
use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

final class SalaryFormFields
{
    /**
     * @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field>
     */
    public static function schema(bool $required = true, bool $forEmployeeForm = false): array
    {
        $canConfigure = app(SalaryStructureForm::class)->canConfigure(auth()->user());
        $applies = fn (Get $get): bool => ! $forEmployeeForm || $get('staff_role') !== UserRole::CenterManager->value;

        return [
            Section::make('Salary & Payroll Information')
                ->description('Salary Type is independent of Login Role and designation.')
                ->icon(Heroicon::OutlinedBanknotes)
                ->visible($applies)
                ->columns(2)
                ->extraAttributes(['class' => 'sn-user-form-section sn-user-form-salary'])
                ->schema([
                    ToggleButtons::make('salary_type')
                        ->label('Salary Type')
                        ->options(SalaryType::options())
                        ->icons([
                            SalaryType::Salaried->value => Heroicon::OutlinedCurrencyRupee,
                            SalaryType::NonSalaried->value => Heroicon::OutlinedNoSymbol,
                        ])
                        ->required(fn (Get $get, string $operation): bool => $required && $applies($get) && $operation === 'create')
                        ->visible($applies)
                        ->dehydrated($applies)
                        ->live()
                        ->inline()
                        ->grouped()
                        ->columnSpanFull()
                        ->extraAttributes(['class' => 'sn-salary-type'])
                        ->helperText('Select Salaried or Non-Salaried. A salary type is not chosen automatically for new users.'),
                    Placeholder::make('salary_non_salaried_note')
                        ->label('')
                        ->columnSpanFull()
                        ->visible(fn (Get $get): bool => $applies($get) && $get('salary_type') === SalaryType::NonSalaried->value)
                        ->content(new HtmlString('<p class="sn-salary-note">This team member is Non-Salaried and is excluded from regular monthly payroll generation. Existing salary history and historical payroll records are preserved.</p>')),
                    Placeholder::make('salary_permission_note')
                        ->label('')
                        ->columnSpanFull()
                        ->content(new HtmlString('<p class="sn-salary-note">Salary amounts can be saved only by an Admin or Director. This salaried user will be flagged for salary review.</p>'))
                        ->visible(fn (Get $get): bool => ! $canConfigure && $get('salary_type') === SalaryType::Salaried->value),
                    TextInput::make('salary_gross')
                        ->label('Monthly Gross Salary')
                        ->numeric()
                        ->minValue(0.01)
                        ->prefix('₹')
                        ->required(fn (string $operation): bool => $canConfigure && $operation === 'create')
                        ->visible(fn (Get $get): bool => $canConfigure && $get('salary_type') === SalaryType::Salaried->value)
                        ->live(debounce: 250)
                        ->rule(fn (Get $get): \Closure => self::grossRule($get)),
                    DatePicker::make('salary_effective_from')
                        ->label('Salary Effective Date')
                        ->required(fn (string $operation): bool => $canConfigure && $operation === 'create')
                        ->visible(fn (Get $get): bool => $canConfigure && $get('salary_type') === SalaryType::Salaried->value)
                        ->default(now()->toDateString()),
                    Repeater::make('salary_deductions')
                        ->label('Fixed Salary Deductions')
                        ->addActionLabel('Add deduction')
                        ->visible(fn (Get $get): bool => $canConfigure && $get('salary_type') === SalaryType::Salaried->value)
                        ->schema([
                            TextInput::make('type')
                                ->label('Deduction Name')
                                ->required()
                                ->maxLength(120),
                            TextInput::make('reason')
                                ->label('Reason')
                                ->maxLength(255),
                            TextInput::make('amount')
                                ->label('Amount')
                                ->numeric()
                                ->minValue(0)
                                ->prefix('₹')
                                ->required()
                                ->live(debounce: 250),
                        ])
                        ->columns(3)
                        ->columnSpanFull()
                        ->reorderable(false)
                        ->live()
                        ->defaultItems(0)
                        ->rule(fn (Get $get): \Closure => self::deductionsRule($get)),
                    Placeholder::make('salary_net_monthly')
                        ->label('Monthly Net Salary')
                        ->columnSpanFull()
                        ->visible(fn (Get $get): bool => $canConfigure && $get('salary_type') === SalaryType::Salaried->value)
                        ->content(function (Get $get): HtmlString {
                            $gross = $get('salary_gross');
                            $deductions = $get('salary_deductions');
                            $total = self::deductionTotal($deductions);
                            $net = app(SalaryStructureForm::class)->netMonthly($gross, $deductions);

                            return new HtmlString(
                                '<div class="sn-salary-summary">'
                                .'<div><span>Monthly Gross Salary</span><strong>'.e(self::inr($gross)).'</strong></div>'
                                .'<div><span>Total Fixed Deductions</span><strong>'.e(self::inr($total)).'</strong></div>'
                                .'<div class="sn-salary-summary-net"><span>Monthly Net Salary</span><strong>'.e(self::inr($net)).'</strong></div>'
                                .'<p>Monthly Net Salary = Monthly Gross Salary − Total Fixed Deductions</p>'
                                .'</div>'
                            );
                        }),
                    TextInput::make('salary_revision_reason')
                        ->label('Revision reason')
                        ->visible(fn (Get $get, string $operation): bool => $canConfigure && $operation === 'edit' && $get('salary_type') === SalaryType::Salaried->value)
                        ->columnSpanFull(),
                    Placeholder::make('salary_history')
                        ->label('Salary revision history')
                        ->columnSpanFull()
                        ->visible(fn (string $operation): bool => $operation === 'edit')
                        ->content(function (mixed $record): string {
                            $employee = self::employeeFromRecord($record);
                            if (! $employee instanceof Employee) {
                                return 'No salary history yet.';
                            }

                            $rows = EmployeeSalaryStructure::query()
                                ->where('employee_id', $employee->id)
                                ->orderByDesc('effective_from')
                                ->get();
                            if ($rows->isEmpty()) {
                                return $employee->salary_review_required
                                    ? 'Salary status needs review. No salary structure is stored.'
                                    : 'No salary history yet.';
                            }

                            return $rows->map(function (EmployeeSalaryStructure $row): string {
                                $net = $row->net_monthly ?: $row->monthly_gross;

                                return $row->effective_from?->toDateString().' · Gross '.self::inr($row->monthly_gross).' · Net '.self::inr($net).($row->revision_reason ? ' · '.$row->revision_reason : '');
                            })->implode("\n");
                        }),
                ]),
        ];
    }

    private static function employeeFromRecord(mixed $record): ?Employee
    {
        if ($record instanceof Employee) {
            return $record;
        }

        if ($record instanceof User) {
            return $record->employee;
        }

        return null;
    }

    private static function deductionTotal(mixed $rows): string
    {
        $total = '0.00';
        foreach ((array) $rows as $row) {
            $total = Money::add($total, is_array($row) ? ($row['amount'] ?? 0) : 0);
        }

        return $total;
    }

    private static function grossRule(Get $get): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
            if ($get('salary_type') !== SalaryType::Salaried->value || $value === null || $value === '') {
                return;
            }

            if (! is_numeric($value) || (float) $value < 0) {
                $fail('Monthly Gross Salary cannot be negative.');

                return;
            }

            $total = self::deductionTotal($get('salary_deductions'));
            if (Money::minor($total) > Money::minor(Money::decimal($value))) {
                $fail('Total deductions cannot exceed Monthly Gross Salary.');
            }
        };
    }

    private static function deductionsRule(Get $get): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
            if ($get('salary_type') !== SalaryType::Salaried->value) {
                return;
            }

            foreach ((array) $value as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $amount = $row['amount'] ?? 0;
                if ($amount !== null && $amount !== '' && (! is_numeric($amount) || (float) $amount < 0)) {
                    $fail('Deduction amounts cannot be negative.');

                    return;
                }
            }

            $gross = $get('salary_gross');
            if ($gross === null || $gross === '') {
                return;
            }

            if (Money::minor(self::deductionTotal($value)) > Money::minor(Money::decimal($gross))) {
                $fail('Total deductions cannot exceed Monthly Gross Salary.');
            }
        };
    }

    public static function inr(mixed $amount): string
    {
        try {
            $decimal = Money::decimal(is_numeric($amount) || is_string($amount) ? $amount : 0);
        } catch (\Throwable) {
            $decimal = '0.00';
        }

        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '00');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');
        $whole = ltrim($whole, '0') ?: '0';

        if (strlen($whole) > 3) {
            $lastThree = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            $grouped = $rest.','.$lastThree;
        } else {
            $grouped = $whole;
        }

        return ($negative ? '-₹' : '₹').$grouped.'.'.$fraction;
    }
}
