<?php

namespace App\Filament\Resources\ExpenseClaims\Actions;

use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class CompleteExpensePaymentAction
{
    public static function make(?Closure $visible = null, ?Closure $disabled = null, ?Closure $after = null, string $label = 'Payment Done'): Action
    {
        return Action::make('pay')
            ->label($label)
            ->color('info')
            ->visible($visible ?? function (ExpenseClaim $record): bool {
                $user = auth()->user();

                return $user instanceof User
                    && app(ExpenseClaimService::class)->canRecordPayment($user, $record);
            })
            ->disabled($disabled ?? false)
            ->extraAttributes(['wire:loading.attr' => 'disabled'])
            ->modalHeading('Complete Payment')
            ->schema(fn (ExpenseClaim $record): array => [
                Radio::make('completion_method')
                    ->label('Payment type')
                    ->options([
                        'vendor_payment' => 'Direct Payment to Vendor',
                        'wallet' => 'Settle with Center Wallet',
                    ])
                    ->default($record->usesCenterWallet() ? 'wallet' : 'vendor_payment')
                    ->required()
                    ->live(),
                Placeholder::make('suggested_method')
                    ->label('Suggested payment method')
                    ->content(fn (): string => $record->payment_type?->label() ?? 'Reimbursement'),
                Placeholder::make('vendor_name')
                    ->label('Vendor')
                    ->content(fn (): string => (string) ($record->vendor?->name ?: ($record->employee?->full_name ?: $record->createdBy?->name ?: '—')))
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment'),
                Placeholder::make('center_name')
                    ->label('Center Name')
                    ->content(fn (): string => (string) ($record->center?->name ?? '—')),
                Placeholder::make('claim_number')
                    ->label('Expense Reference Number')
                    ->content(fn (): string => $record->claimNumber()),
                Placeholder::make('expense_amount')
                    ->label('Approved Amount')
                    ->content(fn (): string => '₹'.number_format((float) $record->total_amount, 2)),
                Placeholder::make('wallet_balance')
                    ->label('Available Wallet Balance')
                    ->content(function () use ($record): string {
                        $preview = app(ExpenseClaimService::class)->settlementWalletPreview($record);

                        return '₹'.($preview['available_balance'] ?? $preview['current_balance'] ?? '0.00');
                    })
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'wallet'),
                Placeholder::make('balance_after')
                    ->label('Remaining Balance After Settlement')
                    ->content(function () use ($record): string {
                        $preview = app(ExpenseClaimService::class)->settlementWalletPreview($record);

                        return '₹'.($preview['balance_after_settlement'] ?? '0.00');
                    })
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'wallet'),
                TextInput::make('amount')
                    ->label('Approved Amount')
                    ->numeric()
                    ->readOnly()
                    ->dehydrated()
                    ->required()
                    ->default((string) $record->total_amount),
                DatePicker::make('paid_on')
                    ->label(fn (Get $get): string => (string) $get('completion_method') === 'wallet' ? 'Actual Settlement Date' : 'Actual Paid Date')
                    ->required()
                    ->default(now())
                    ->maxDate(now()),
                Select::make('payment_mode')
                    ->label('Payment Mode')
                    ->required(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment')
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment')
                    ->live()
                    ->options([
                        'bank_transfer' => 'Bank Transfer',
                        'upi' => 'UPI',
                        'cheque' => 'Cheque',
                        'cash' => 'Cash',
                    ]),
                TextInput::make('reference_number')
                    ->label('UTR / Transaction Reference')
                    ->maxLength(120)
                    ->helperText('Required for UPI, bank transfer, and cheque. Optional for cash.')
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment')
                    ->required(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment' && in_array((string) $get('payment_mode'), ['upi', 'bank_transfer', 'cheque'], true)),
                Textarea::make('remarks')
                    ->label('Remarks')
                    ->maxLength(1000),
                FileUpload::make('attachment')
                    ->label('Payment Proof Attachment')
                    ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'vendor_payment')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                    ->maxSize(5120)
                    ->storeFiles(false),
                Checkbox::make('confirm_settlement')
                    ->label(fn (Get $get): string => (string) $get('completion_method') === 'wallet'
                        ? 'I confirm this center wallet settlement.'
                        : 'I confirm this vendor payment.')
                    ->accepted()
                    ->required(),
            ])
            ->action(function (ExpenseClaim $record, array $data) use ($after): void {
                $user = auth()->user();
                abort_unless($user instanceof User, 403);

                $proof = $data['attachment'] ?? null;
                unset($data['attachment']);
                if (is_array($proof)) {
                    $proof = $proof[array_key_first($proof)] ?? null;
                }
                $wallet = (string) ($data['completion_method'] ?? '') === 'wallet';
                if ($wallet) {
                    $data['confirm_settlement'] = true;
                }

                try {
                    app(ExpenseClaimService::class)->markPaid(
                        $user,
                        $record,
                        $data,
                        $proof instanceof UploadedFile ? $proof : null,
                    );
                    Notification::make()
                        ->title($wallet ? 'Expense settled with center wallet' : 'Expense paid directly to vendor')
                        ->success()
                        ->send();
                    $after?->__invoke($record);
                } catch (ValidationException|HttpException $exception) {
                    $message = $exception instanceof ValidationException
                        ? (collect($exception->errors())->flatten()->first() ?: $exception->getMessage())
                        : $exception->getMessage();
                    Notification::make()->title($message)->danger()->send();
                }
            });
    }
}
