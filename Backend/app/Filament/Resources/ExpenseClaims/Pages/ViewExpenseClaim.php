<?php

namespace App\Filament\Resources\ExpenseClaims\Pages;

use App\Filament\Resources\ExpenseClaims\Actions\CompleteExpensePaymentAction;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseReminderService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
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
                ->requiresConfirmation()
                ->modalHeading('Send Reminder')
                ->modalDescription('Send a reminder for this pending expense?')
                ->modalSubmitActionLabel('Send Reminder')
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
            $actions[] = CompleteExpensePaymentAction::make(
                visible: fn (): bool => $this->paymentActionsVisible($user),
                disabled: fn (): bool => $this->expenseActionBusy,
                after: function (): void {
                    $this->refreshExpenseDetails();
                },
                label: 'Complete Payment',
            );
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
