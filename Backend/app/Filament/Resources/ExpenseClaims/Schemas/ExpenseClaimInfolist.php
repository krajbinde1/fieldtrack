<?php

namespace App\Filament\Resources\ExpenseClaims\Schemas;

use App\Enums\ExpensePaymentType;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpenseItemAttachment;
use App\Models\User;
use App\Services\Expenses\ExpenseApprovalTimeline;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseReminderService;
use App\Services\Wallets\WalletService;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExpenseClaimInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Claim')->columns(3)->schema([
                TextEntry::make('claim_number')->label('Original Claim ID'),
                TextEntry::make('payment_reference')
                    ->label('Pay ID')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): string => $record->tablePayId()),
                TextEntry::make('employee.full_name')
                    ->label('Employee Name')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): string => $record->employee?->full_name ?: ($record->createdBy?->name ?? '—')),
                TextEntry::make('employee_designation')
                    ->label('Designation')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): string => app(ExpenseClaimService::class)->claimantDesignation($record) ?: '—'),
                TextEntry::make('center.name')->label('Center'),
                TextEntry::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (ExpenseClaim $record): string => $record->displayStatus()),
                TextEntry::make('edit_lock_message')
                    ->label('Editing')
                    ->state('This expense has been approved and can no longer be edited.')
                    ->visible(fn (ExpenseClaim $record): bool => app(ExpenseClaimService::class)->hasFirstApproval($record))
                    ->columnSpanFull(),
                TextEntry::make('finance_assignment_warning')
                    ->label('Finance assignment')
                    ->color('warning')
                    ->state('No active Finance Team user is assigned to this center. This expense stays Pending Payment.')
                    ->visible(function (ExpenseClaim $record): bool {
                        $user = auth()->user();

                        return $user instanceof User
                            && ($user->isAdmin() || $user->isDirector())
                            && app(ExpenseClaimService::class)->centerNeedsFinanceAssignment($record);
                    }),
                TextEntry::make('pending_with')
                    ->label('Pending With')
                    ->placeholder('—')
                    ->state(function (ExpenseClaim $record): ?string {
                        $payload = app(ExpenseReminderService::class)->payload(
                            auth()->user() instanceof User ? auth()->user() : null,
                            $record,
                        );
                        $role = trim((string) ($payload['pending_with_role'] ?? ''));
                        $user = trim((string) ($payload['pending_with_user'] ?? ''));
                        if ($role !== '' || $user !== '') {
                            return trim($role.($role !== '' && $user !== '' ? ' · ' : '').$user);
                        }

                        return app(ExpenseClaimService::class)->pendingWithText($record);
                    }),
                TextEntry::make('pending_since')
                    ->label('Pending Since')
                    ->placeholder('—')
                    ->visible(fn (ExpenseClaim $record): bool => filled(app(ExpenseReminderService::class)->payload(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    )['stage'] ?? null))
                    ->state(fn (ExpenseClaim $record): ?string => app(ExpenseReminderService::class)->payload(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    )['pending_since_label'] ?? null),
                TextEntry::make('last_reminder_sent')
                    ->label('Last Reminder Sent')
                    ->placeholder('—')
                    ->visible(fn (ExpenseClaim $record): bool => filled(app(ExpenseReminderService::class)->payload(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    )['stage'] ?? null))
                    ->state(fn (ExpenseClaim $record): ?string => app(ExpenseReminderService::class)->payload(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    )['last_reminder_label'] ?? null),
                TextEntry::make('reminder_history')
                    ->label('Reminder History')
                    ->placeholder('—')
                    ->columnSpanFull()
                    ->visible(fn (ExpenseClaim $record): bool => app(ExpenseReminderService::class)->payload(
                        auth()->user() instanceof User ? auth()->user() : null,
                        $record,
                    )['history'] !== [])
                    ->state(function (ExpenseClaim $record): string {
                        $history = app(ExpenseReminderService::class)->payload(
                            auth()->user() instanceof User ? auth()->user() : null,
                            $record,
                        )['history'] ?? [];

                        return collect($history)->map(function (array $row): string {
                            $when = trim((string) ($row['sent_label'] ?? ''));
                            $sender = trim((string) ($row['sender'] ?? ''));
                            $recipient = trim((string) ($row['recipient'] ?? ''));
                            $stage = trim((string) ($row['stage_label'] ?? ''));
                            $people = trim($sender.($sender !== '' && $recipient !== '' ? ' → ' : '').$recipient);

                            return trim($when.($when !== '' && $people !== '' ? ' · ' : '').$people.($stage !== '' ? ' · '.$stage : ''));
                        })->filter()->implode("\n");
                    }),
                TextEntry::make('payment_type')
                    ->label('Payment Type')
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => $record->displayPaymentTypeLabel()),
                TextEntry::make('vendor.name')
                    ->label(fn (ExpenseClaim $record): string => $record->usesCenterWallet() || $record->wasSettledFromWallet()
                        ? 'Center Wallet'
                        : 'Vendor')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): string => $record->cardPayeeName()),
                TextEntry::make('vendor_bank_holder')
                    ->label('Vendor account holder')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_account_holder)
                    ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_account_holder) || filled($record->vendor?->bank_account_number)),
                TextEntry::make('vendor_bank_name')
                    ->label('Vendor bank')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_name)
                    ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_name) || filled($record->vendor?->bank_account_number)),
                TextEntry::make('vendor_bank_account')
                    ->label('Vendor account number')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_account_number)
                    ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_account_number)),
                TextEntry::make('vendor_bank_ifsc')
                    ->label('Vendor IFSC')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_ifsc)
                    ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_ifsc)),
                TextEntry::make('employee_bank_holder')
                    ->label('Employee account holder')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->account_holder_name)
                    ->visible(fn (ExpenseClaim $record): bool => self::employeeBank($record) !== null),
                TextEntry::make('employee_bank_name')
                    ->label('Employee bank')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->bank_name)
                    ->visible(fn (ExpenseClaim $record): bool => self::employeeBank($record) !== null),
                TextEntry::make('employee_bank_account')
                    ->label('Employee account number')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->account_number)
                    ->visible(fn (ExpenseClaim $record): bool => self::employeeBank($record) !== null),
                TextEntry::make('employee_bank_ifsc')
                    ->label('Employee IFSC')
                    ->placeholder('—')
                    ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->ifsc_code)
                    ->visible(fn (ExpenseClaim $record): bool => self::employeeBank($record) !== null),
                TextEntry::make('wallet_balance')
                    ->label('Center Wallet')
                    ->visible(fn (ExpenseClaim $record): bool => $record->usesCenterWallet())
                    ->state(function (ExpenseClaim $record): string {
                        $wallet = app(WalletService::class)->expensePreview($record);

                        return 'Balance '.('₹'.number_format((float) $wallet['current_balance'], 2))
                            .' · After settlement '.('₹'.number_format((float) $wallet['balance_after_settlement'], 2));
                    }),
                TextEntry::make('payment_status')
                    ->label('Payment')
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => $record->paymentStatusLabel()),
                TextEntry::make('total_amount')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => '₹'.number_format((float) $state, 2)),
                TextEntry::make('rejection_remarks')->placeholder('—')->columnSpanFull(),
                TextEntry::make('payment.paid_on')
                    ->label('Paid on')
                    ->date('d M Y')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.payment_mode')
                    ->label('Payment mode')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.reference_number')
                    ->label('Bank UTR / Transaction Reference')
                    ->placeholder('—')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.amount')
                    ->label('Paid amount')
                    ->formatStateUsing(fn ($state): string => '₹'.number_format((float) $state, 2))
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.paid_by_name')
                    ->label('Paid by')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.paid_at')
                    ->label('Payment time')
                    ->dateTime('d M Y H:i')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment?->paid_at !== null),
                TextEntry::make('payment.attachment_name')
                    ->label('Payment proof')
                    ->placeholder('—')
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('payment.remarks')
                    ->label('Payment remarks')
                    ->placeholder('—')
                    ->columnSpanFull()
                    ->visible(fn (ExpenseClaim $record): bool => $record->payment !== null),
                TextEntry::make('original_paid_amount')
                    ->label('Original paid amount')
                    ->state(fn (ExpenseClaim $record): string => '₹'.(app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['original_paid_amount'] ?? '0.00'))
                    ->visible(fn (ExpenseClaim $record): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user()) && in_array($record->payment_status?->value, ['paid', 'settled_via_wallet'], true)),
                TextEntry::make('interest_status')
                    ->label('Interest status')
                    ->state(fn (ExpenseClaim $record): string => (string) (app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['interest_status_label'] ?? '—'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('actual_paid_date')
                    ->label('Actual paid date')
                    ->state(fn (ExpenseClaim $record): string => (string) (app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['actual_paid_date'] ?? 'Paid Date Verification Pending'))
                    ->visible(fn (ExpenseClaim $record): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user()) && in_array($record->payment_status?->value, ['paid', 'settled_via_wallet'], true)),
                TextEntry::make('accrued_interest')
                    ->label('Accrued interest')
                    ->state(fn (ExpenseClaim $record): string => '₹'.(app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['accrued_interest'] ?? '0.00'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('active_principal')
                    ->label('Remaining active principal')
                    ->state(fn (ExpenseClaim $record): string => '₹'.(app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['active_principal'] ?? '0.00'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('adjusted_principal')
                    ->label('Adjusted principal')
                    ->state(fn (ExpenseClaim $record): string => '₹'.(app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['adjusted_principal'] ?? '0.00'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('monthly_interest_rate')
                    ->label('Monthly interest rate')
                    ->state(fn (ExpenseClaim $record): string => (app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['monthly_interest_rate'] ?? '2.00').'%')
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('total_including_interest')
                    ->label('Total expense including interest')
                    ->state(fn (ExpenseClaim $record): string => '₹'.(app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['total_including_interest'] ?? '0.00'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('interest_payment_type')
                    ->label('Actual payment type')
                    ->state(fn (ExpenseClaim $record): string => (string) (app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['payment_type_label'] ?? '—'))
                    ->visible(fn (ExpenseClaim $record): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user()) && in_array($record->payment_status?->value, ['paid', 'settled_via_wallet'], true)),
                TextEntry::make('interest_closure_date')
                    ->label('Interest closure date')
                    ->state(fn (ExpenseClaim $record): string => (string) (app(\App\Services\Expenses\ExpenseClaimService::class)->present($record)['interest']['closure_date'] ?? '—'))
                    ->visible(fn (): bool => auth()->user() instanceof User && app(\App\Services\Expenses\ExpenseInterestAccess::class)->canView(auth()->user())),
                TextEntry::make('items_summary')
                    ->label('Items')
                    ->state(fn (ExpenseClaim $record): string => $record->items->map(function ($item): string {
                        $type = match ($item->travel_mode) {
                            'self' => 'Self Travelling',
                            'public' => 'Public Transport',
                            default => $item->typeLabel(),
                        };
                        $distance = $item->travel_mode === 'self' && $item->recorded_km !== null
                            ? ' · '.$item->recorded_km.' recorded km · ₹'.$item->km_rate.'/km'
                            : '';

                        $classification = $item->expense_classification?->label();
                        $classificationPrefix = $classification ? $classification.' · ' : '';

                        return sprintf(
                            '%s%s · %s · ₹%s · %s%s%s',
                            $classificationPrefix,
                            $item->expense_date?->format('d M Y'),
                            $type,
                            number_format((float) $item->amount, 2),
                            $item->description,
                            $distance,
                            $item->hasReceipt() ? ' · receipt attached' : '',
                        );
                    })->join("\n"))
                    ->columnSpanFull(),
            ]),
            Section::make('Receipts')
                ->columnSpanFull()
                ->schema([
                    ViewEntry::make('expense_receipts')
                        ->hiddenLabel()
                        ->view('filament.expenses.receipts')
                        ->state(fn (ExpenseClaim $record): array => self::receiptCards($record)),
                ]),
            Section::make('Approval timeline')
                ->columnSpanFull()
                ->visible(fn (ExpenseClaim $record): bool => app(ExpenseApprovalTimeline::class)->forClaim($record)['visible'] === true)
                ->schema([
                    ViewEntry::make('approval_timeline')
                        ->hiddenLabel()
                        ->view('filament.expenses.approval-timeline')
                        ->state(fn (ExpenseClaim $record): array => app(ExpenseApprovalTimeline::class)->forClaim($record)),
                ]),
        ]);
    }

    private static function employeeBank(ExpenseClaim $record): ?\App\Models\EmployeeBankDetail
    {
        $record->loadMissing('employee.bankDetails');

        return $record->employee?->bankDetails?->firstWhere('is_current', true)
            ?? $record->employee?->bankDetails?->first();
    }

    /**
     * @return array{receipts: list<array{label: string, filename: string, kind: string, preview_url: string, download_url: string}>}
     */
    public static function receiptCards(ExpenseClaim $record): array
    {
        $record->loadMissing('items.attachments');
        $receipts = [];

        foreach ($record->items as $item) {
            if (! $item instanceof ExpenseItem) {
                continue;
            }

            $type = match ($item->travel_mode) {
                'self' => 'Self Travelling',
                'public' => 'Public Transport',
                default => $item->typeLabel(),
            };
            $label = collect([
                $item->expense_date?->format('d M Y'),
                $type,
                $item->description,
            ])->filter(fn (mixed $part): bool => filled($part))->implode(' · ');

            if ($item->attachments->isNotEmpty()) {
                foreach ($item->attachments as $attachment) {
                    if (! $attachment instanceof ExpenseItemAttachment) {
                        continue;
                    }
                    $params = ['expenseClaim' => $record->getKey(), 'item' => $item->getKey(), 'attachment' => $attachment->getKey()];
                    $receipts[] = [
                        'label' => $label,
                        'filename' => $attachment->original_name,
                        'kind' => $attachment->isImage() ? 'image' : ($attachment->isPdf() ? 'pdf' : 'file'),
                        'preview_url' => route('admin.expense-attachments.preview', $params),
                        'download_url' => route('admin.expense-attachments.download', $params),
                    ];
                }

                continue;
            }

            if (! $item->hasReceipt()) {
                continue;
            }

            $filename = $item->receipt_original_name ?: 'receipt';
            $mime = strtolower((string) $item->receipt_mime);
            $kind = match (true) {
                str_starts_with($mime, 'image/') => 'image',
                $mime === 'application/pdf' || str_ends_with(strtolower($filename), '.pdf') => 'pdf',
                default => 'file',
            };
            $params = ['expenseClaim' => $record->getKey(), 'item' => $item->getKey()];
            $receipts[] = [
                'label' => $label,
                'filename' => $filename,
                'kind' => $kind,
                'preview_url' => route('admin.expense-receipts.preview', $params),
                'download_url' => route('admin.expense-receipts.download', $params),
            ];
        }

        return ['receipts' => $receipts];
    }
}
