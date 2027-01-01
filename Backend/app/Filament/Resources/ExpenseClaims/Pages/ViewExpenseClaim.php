<?php

namespace App\Filament\Resources\ExpenseClaims\Pages;

use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseReminderService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ViewExpenseClaim extends ViewRecord
{
    protected static string $resource = ExpenseClaimResource::class;

    public bool $expenseActionBusy = false;

    protected function getHeaderActions(): array
    {
        $user = auth()->user();
        $record = $this->getRecord();
        if ($user === null || ! $record instanceof ExpenseClaim) {
            return [];
        }

        $record->loadMissing('items');
        $service = app(ExpenseClaimService::class);
        $reminders = app(ExpenseReminderService::class);
        $actions = [];

        if ($user instanceof User && $reminders->canSend($user, $record)) {
            $actions[] = Action::make('sendReminder')
                ->label('Send Reminder')
                ->icon('heroicon-o-bell')
                ->color('info')
                ->disabled(fn (): bool => $this->expenseActionBusy)
                ->action(function () use ($reminders, $user): void {
                    if ($this->expenseActionBusy) {
                        return;
                    }
                    $this->expenseActionBusy = true;
                    try {
                        $result = $reminders->send($user, $this->record);
                        Notification::make()->title($result['message'])->success()->send();
                    } catch (ValidationException|HttpException $exception) {
                        $message = $exception instanceof ValidationException
                            ? (collect($exception->errors())->flatten()->first() ?: $exception->getMessage())
                            : $exception->getMessage();
                        Notification::make()->title($message)->danger()->send();
                    } finally {
                        $this->refreshExpenseDetails();
                        $this->expenseActionBusy = false;
                    }
                });
        }

        foreach ($record->items as $item) {
            if (! $item instanceof ExpenseItem || ! $item->hasReceipt()) {
                continue;
            }

            $actions[] = Action::make('receipt'.$item->id)
                ->label('Receipt · '.$item->typeLabel())
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function () use ($item) {
                    abort_unless(
                        $item->hasReceipt() && Storage::disk($item->receipt_disk)->exists($item->receipt_path),
                        404,
                        'Receipt file is missing.',
                    );

                    return Storage::disk($item->receipt_disk)->download(
                        $item->receipt_path,
                        $item->receipt_original_name ?: 'receipt',
                    );
                });
        }

        if ($service->canDecide($user, $record)) {
            $actions[] = Action::make('approve')
                ->label('Approve')
                ->color('success')
                ->schema([
                    Placeholder::make('wallet_notice')
                        ->label('Center Wallet')
                        ->content('After all required Director approvals, Finance will complete payment. The Center Wallet is debited only if Finance chooses Settle with Center Wallet.')
                        ->visible(fn (): bool => $this->getRecord() instanceof ExpenseClaim
                            && $this->getRecord()->usesCenterWallet()
                            && $this->getRecord()->status?->value === 'pending_director'),
                    Checkbox::make('confirm_wallet_payment')
                        ->label('I confirm this expense was paid from the center petty cash wallet.')
                        ->visible(fn (): bool => $this->getRecord() instanceof ExpenseClaim
                            && $this->getRecord()->usesCenterWallet()
                            && $this->getRecord()->status?->value === 'pending_center_manager')
                        ->required(fn (): bool => $this->getRecord() instanceof ExpenseClaim
                            && $this->getRecord()->usesCenterWallet()
                            && $this->getRecord()->status?->value === 'pending_center_manager'),
                    Textarea::make('remarks')->label('Remarks')->maxLength(1000),
                    Hidden::make('content_revision')
                        ->default(fn (): int => $this->getRecord() instanceof ExpenseClaim ? (int) $this->getRecord()->content_revision : 0),
                ])
                ->action(function (array $data) use ($service, $user): void {
                    $this->decide(fn () => $service->approve(
                        $user,
                        $this->record,
                        $data['remarks'] ?? null,
                        (bool) ($data['confirm_wallet_payment'] ?? false),
                        (int) ($data['content_revision'] ?? 0),
                    ), 'Expense approved');
                });
            $actions[] = Action::make('reject')
                ->label('Reject')
                ->color('danger')
                ->schema([
                    Textarea::make('remarks')->label('Remarks')->required()->maxLength(1000),
                ])
                ->action(function (array $data) use ($service, $user): void {
                    $this->decide(fn () => $service->reject($user, $this->record, (string) $data['remarks']), 'Expense rejected');
                });
        }

        if ($user instanceof User) {
            $suggested = $record->usesCenterWallet() ? 'wallet' : 'vendor_payment';
            $actions[] = Action::make('pay')
                ->label('Complete Payment')
                ->color('info')
                ->visible(fn (): bool => $this->paymentActionsVisible($user))
                ->disabled(fn (): bool => $this->expenseActionBusy)
                ->extraAttributes(['wire:loading.attr' => 'disabled'])
                ->modalHeading('Complete Payment')
                ->schema([
                    Radio::make('completion_method')
                        ->label('Payment type')
                        ->options([
                            'vendor_payment' => 'Direct Payment to Vendor',
                            'wallet' => 'Settle with Center Wallet',
                        ])
                        ->default($suggested)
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
                        ->content(function (): string {
                            $current = $this->getRecord();
                            $preview = $current instanceof ExpenseClaim
                                ? app(ExpenseClaimService::class)->settlementWalletPreview($current)
                                : [];

                            return '₹'.($preview['available_balance'] ?? $preview['current_balance'] ?? '0.00');
                        })
                        ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'wallet'),
                    Placeholder::make('balance_after')
                        ->label('Remaining Balance After Settlement')
                        ->content(function (): string {
                            $current = $this->getRecord();
                            $preview = $current instanceof ExpenseClaim
                                ? app(ExpenseClaimService::class)->settlementWalletPreview($current)
                                : [];

                            return '₹'.($preview['balance_after_settlement'] ?? '0.00');
                        })
                        ->visible(fn (Get $get): bool => (string) $get('completion_method') === 'wallet'),
                    TextInput::make('amount')
                        ->label('Approved Amount')
                        ->numeric()
                        ->readOnly()
                        ->dehydrated()
                        ->required()
                        ->default(fn (): string => (string) $this->record->total_amount),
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
                ->action(function (array $data) use ($service, $user): void {
                    $proof = $data['attachment'] ?? null;
                    unset($data['attachment']);
                    if (is_array($proof)) {
                        $proof = $proof[array_key_first($proof)] ?? null;
                    }
                    $wallet = (string) ($data['completion_method'] ?? '') === 'wallet';
                    if ($wallet) {
                        $data['confirm_settlement'] = true;
                    }
                    $this->decide(
                        fn () => $service->markPaid($user, $this->record, $data, $proof instanceof UploadedFile ? $proof : null),
                        $wallet ? 'Expense settled with center wallet' : 'Expense paid directly to vendor',
                    );
                });
            $actions[] = Action::make('rejectPayment')
                ->label('Reject')
                ->color('danger')
                ->visible(fn (): bool => $this->paymentActionsVisible($user))
                ->disabled(fn (): bool => $this->expenseActionBusy)
                ->extraAttributes(['wire:loading.attr' => 'disabled'])
                ->modalHeading('Reject expense')
                ->schema([
                    Textarea::make('remarks')->label('Rejection reason')->required()->maxLength(1000),
                ])
                ->action(function (array $data) use ($service, $user): void {
                    $this->decide(
                        fn () => $service->rejectPendingPayment($user, $this->record, (string) $data['remarks']),
                        'Expense rejected by Finance',
                    );
                });
        }

        $record->loadMissing('payment');
        if ($record->payment !== null && filled($record->payment->attachment_path)) {
            $payment = $record->payment;
            $actions[] = Action::make('paymentProof')
                ->label('Payment Proof')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(function () use ($payment) {
                    abort_unless(
                        filled($payment->attachment_disk)
                        && filled($payment->attachment_path)
                        && Storage::disk($payment->attachment_disk)->exists($payment->attachment_path),
                        404,
                        'Payment proof is missing.',
                    );

                    return Storage::disk($payment->attachment_disk)->download(
                        $payment->attachment_path,
                        $payment->attachment_name ?: 'payment-proof',
                    );
                });
        }

        return $actions;
    }

    public function getSubheading(): ?string
    {
        $user = auth()->user();
        $record = $this->getRecord();
        if (! $user instanceof User || ! $record instanceof ExpenseClaim || (! $user->isAdmin() && ! $user->isDirector())) {
            return null;
        }

        return app(ExpenseClaimService::class)->centerNeedsFinanceAssignment($record)
            ? 'No active Finance Team user is assigned to this center. This expense stays Pending Payment.'
            : null;
    }

    private function paymentActionsVisible(User $user): bool
    {
        $record = $this->getRecord();

        return $record instanceof ExpenseClaim
            && app(ExpenseClaimService::class)->canRecordPayment($user, $record);
    }

    private function decide(callable $callback, string $success): void
    {
        if ($this->expenseActionBusy) {
            return;
        }

        $this->expenseActionBusy = true;

        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (ValidationException|HttpException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        } finally {
            $this->refreshExpenseDetails();
            $this->expenseActionBusy = false;
        }
    }

    private function refreshExpenseDetails(): void
    {
        $record = $this->getRecord();
        if (! $record instanceof ExpenseClaim) {
            return;
        }

        $record->refresh()->load([
            'employee',
            'center',
            'createdBy',
            'vendor',
            'items',
            'approvals',
            'payment',
            'walletTransaction',
        ]);
        $this->record = $record;

        $this->cachedHeaderActions = [];
        $this->cachedActions = [];
        $this->cacheInteractsWithHeaderActions();
        $this->dispatch('refresh-sidebar');
    }
}
