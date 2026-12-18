<?php

namespace App\Filament\Resources\ExpenseClaims\Pages;

use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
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

    protected function getHeaderActions(): array
    {
        $user = auth()->user();
        $record = $this->getRecord();
        if ($user === null || ! $record instanceof ExpenseClaim) {
            return [];
        }

        $record->loadMissing('items');
        $service = app(ExpenseClaimService::class);
        $actions = [];

        foreach ($record->items as $item) {
            if (! $item instanceof ExpenseItem || ! $item->hasReceipt()) {
                continue;
            }

            $actions[] = Action::make('receipt'.$item->id)
                ->label('Receipt · '.($item->type?->label() ?? 'Expense'))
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
                        ->content('Approving this expense will deduct the approved amount from the Center Wallet. No additional Finance payment will be required.')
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

        if ($user instanceof User && $service->canRecordPayment($user, $record)) {
            $actions[] = Action::make('pay')
                ->label('Mark as Paid')
                ->color('info')
                ->schema([
                    TextInput::make('amount')
                        ->label('Expense Amount')
                        ->numeric()
                        ->readOnly()
                        ->dehydrated()
                        ->required()
                        ->default(fn (): string => (string) $this->record->total_amount),
                    DatePicker::make('paid_on')
                        ->label('Payment Date')
                        ->required()
                        ->default(now()),
                    Select::make('payment_mode')
                        ->label('Payment Mode')
                        ->required()
                        ->live()
                        ->options([
                            'cash' => 'Cash',
                            'upi' => 'UPI',
                            'bank_transfer' => 'Bank transfer',
                            'cheque' => 'Cheque',
                            'other' => 'Other',
                        ]),
                    TextInput::make('reference_number')
                        ->label('UTR / Transaction Reference')
                        ->maxLength(120)
                        ->required(fn (Get $get): bool => in_array((string) $get('payment_mode'), ['upi', 'bank_transfer', 'cheque'], true)),
                    Textarea::make('remarks')
                        ->label('Payment Remarks')
                        ->maxLength(1000),
                    FileUpload::make('attachment')
                        ->label('Payment Proof Attachment')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->storeFiles(false),
                ])
                ->action(function (array $data) use ($service, $user): void {
                    $proof = $data['attachment'] ?? null;
                    unset($data['attachment']);
                    if (is_array($proof)) {
                        $proof = $proof[array_key_first($proof)] ?? null;
                    }
                    $this->decide(
                        fn () => $service->markPaid($user, $this->record, $data, $proof instanceof UploadedFile ? $proof : null),
                        'Expense marked paid',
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

    private function decide(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
            $this->record->refresh()->load(['employee', 'center', 'items', 'approvals', 'payment']);
            $this->refreshFormData(['status', 'payment_status', 'rejection_remarks', 'total_amount']);
        } catch (ValidationException|HttpException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
