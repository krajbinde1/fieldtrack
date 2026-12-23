<?php

namespace App\Filament\Support;

use App\Enums\SalaryType;
use App\Enums\UserRole;
use App\Services\Payroll\BankAccountForm;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

final class BankAccountFields
{
    /**
     * @return list<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field>
     */
    public static function schema(bool $forEmployeeForm = false): array
    {
        $canManage = app(BankAccountForm::class)->canManage(auth()->user());
        $applies = fn (Get $get): bool => ! $forEmployeeForm || $get('staff_role') !== UserRole::CenterManager->value;
        $salaried = fn (Get $get): bool => $applies($get) && $get('salary_type') === SalaryType::Salaried->value;

        return [
            Section::make('Bank Account Information')
                ->description('Used for salary payment. Incomplete or invalid bank details cannot be used to pay salary.')
                ->icon(Heroicon::OutlinedBuildingLibrary)
                ->visible($salaried)
                ->columns(2)
                ->extraAttributes(['class' => 'sn-user-form-section sn-user-form-bank'])
                ->schema([
                    Placeholder::make('bank_optional_note')
                        ->label('')
                        ->columnSpanFull()
                        ->content(new HtmlString('<p class="sn-salary-note">Bank details can be completed later. Unrelated profile edits are not blocked when bank information is missing.</p>')),
                    TextInput::make('bank_account_holder')
                        ->label('Account Holder Name')
                        ->maxLength(120)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage),
                    TextInput::make('bank_name')
                        ->label('Bank Name')
                        ->maxLength(120)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage),
                    TextInput::make('bank_account_number')
                        ->label('Account Number')
                        ->maxLength(18)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage)
                        ->autocomplete('off'),
                    TextInput::make('bank_confirm_account_number')
                        ->label('Confirm Account Number')
                        ->maxLength(18)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage)
                        ->autocomplete('off')
                        ->same('bank_account_number'),
                    TextInput::make('bank_ifsc')
                        ->label('IFSC Code')
                        ->maxLength(11)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage)
                        ->rule('nullable|regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/')
                        ->extraInputAttributes(['style' => 'text-transform:uppercase']),
                    TextInput::make('bank_branch')
                        ->label('Branch Name')
                        ->maxLength(120)
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage),
                    Select::make('bank_account_type')
                        ->label('Account Type')
                        ->options([
                            'savings' => 'Savings',
                            'current' => 'Current',
                        ])
                        ->native(false)
                        ->default('savings')
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage),
                    FileUpload::make('bank_proof')
                        ->label('Bank Proof (optional)')
                        ->disk('local')
                        ->directory('payroll/bank-proofs')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])
                        ->maxSize(4096)
                        ->nullable()
                        ->visible($salaried)
                        ->disabled(! $canManage)
                        ->dehydrated($canManage)
                        ->columnSpanFull()
                        ->helperText('JPG, PNG, or PDF up to 4 MB. Optional.'),
                ]),
        ];
    }
}
