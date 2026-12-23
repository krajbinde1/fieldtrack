<?php

namespace App\Filament\Support;

use App\Enums\SalaryType;
use App\Enums\UserRole;
use App\Models\Employee;
use App\Models\EmployeeSalaryStructure;
use App\Services\Payroll\SalaryStructureForm;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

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
            Select::make('salary_type')
                ->label('Salary Type')
                ->options(SalaryType::options())
                ->required(fn (Get $get, string $operation): bool => $required && $applies($get) && $operation === 'create')
                ->visible($applies)
                ->dehydrated($applies)
                ->live()
                ->native(false)
                ->helperText('Salary Type is independent of Login Role and designation.'),
            Section::make('Salary Details')
                ->visible(fn (Get $get): bool => $applies($get) && $get('salary_type') === SalaryType::Salaried->value)
                ->schema([
                    Placeholder::make('salary_permission_note')
                        ->label('')
                        ->content('Salary amounts can be saved only by an Admin or Director. This salaried user will be flagged for salary review.')
                        ->visible(! $canConfigure),
                    TextInput::make('salary_gross')
                        ->label('Gross Monthly Salary')
                        ->numeric()
                        ->minValue(0.01)
                        ->required(fn (string $operation): bool => $canConfigure && $operation === 'create')
                        ->visible($canConfigure)
                        ->live(onBlur: true),
                    Repeater::make('salary_deductions')
                        ->label('Fixed Monthly Deductions')
                        ->addActionLabel('Add Multiple Deductions')
                        ->visible($canConfigure)
                        ->schema([
                            TextInput::make('type')->label('Deduction type')->required(),
                            TextInput::make('reason')->label('Deduction reason'),
                            TextInput::make('amount')->label('Amount')->numeric()->minValue(0)->required()->live(onBlur: true),
                        ])
                        ->live(),
                    Placeholder::make('salary_total_deductions')
                        ->label('Total Deductions')
                        ->visible($canConfigure)
                        ->content(function (Get $get): string {
                            $total = '0.00';
                            foreach ((array) $get('salary_deductions') as $row) {
                                $total = \App\Support\Money::add($total, is_array($row) ? ($row['amount'] ?? 0) : 0);
                            }

                            return '₹ '.$total;
                        }),
                    Placeholder::make('salary_net_monthly')
                        ->label('Net Monthly Salary')
                        ->visible($canConfigure)
                        ->content(fn (Get $get): string => '₹ '.app(SalaryStructureForm::class)->netMonthly($get('salary_gross'), $get('salary_deductions'))),
                    DatePicker::make('salary_effective_from')
                        ->label('Salary Effective From')
                        ->required(fn (string $operation): bool => $canConfigure && $operation === 'create')
                        ->visible($canConfigure)
                        ->default(now()->toDateString()),
                    TextInput::make('salary_revision_reason')
                        ->label('Revision reason')
                        ->visible(fn (string $operation) => $canConfigure && $operation === 'edit'),
                    Placeholder::make('salary_history')
                        ->label('Salary revision history')
                        ->visible(fn (string $operation): bool => $operation === 'edit')
                        ->content(function (?Employee $record): string {
                            if (! $record instanceof Employee) {
                                return 'No salary history yet.';
                            }

                            $rows = EmployeeSalaryStructure::query()
                                ->where('employee_id', $record->id)
                                ->orderByDesc('effective_from')
                                ->get();
                            if ($rows->isEmpty()) {
                                return $record->salary_review_required
                                    ? 'Salary status needs review. No salary structure is stored.'
                                    : 'No salary history yet.';
                            }

                            return $rows->map(function (EmployeeSalaryStructure $row): string {
                                $net = $row->net_monthly ?: $row->monthly_gross;

                                return $row->effective_from?->toDateString().' · Gross ₹'.$row->monthly_gross.' · Net ₹'.$net.($row->revision_reason ? ' · '.$row->revision_reason : '');
                            })->implode("\n");
                        }),
                ]),
        ];
    }
}
