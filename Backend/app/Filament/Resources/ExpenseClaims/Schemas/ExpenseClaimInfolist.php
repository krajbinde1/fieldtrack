<?php

namespace App\Filament\Resources\ExpenseClaims\Schemas;

use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\ExpenseItemAttachment;
use App\Models\User;
use App\Services\Expenses\ExpenseApprovalTimeline;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Expenses\ExpenseReminderService;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ExpenseClaimInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Section::make('Expense Details')
                ->columns(3)
                ->columnSpan(fn (ExpenseClaim $record): int => self::paymentCompleted($record) ? 1 : 2)
                ->schema([
                TextEntry::make('claim_number')->label('Claim ID'),
                TextEntry::make('employee.full_name')
                    ->label('Employee Name')
                    ->state(fn (ExpenseClaim $record): string => $record->employee?->full_name ?: ($record->createdBy?->name ?? '—')),
                TextEntry::make('employee_designation')
                    ->label('Designation')
                    ->visible(fn (ExpenseClaim $record): bool => filled(app(ExpenseClaimService::class)->claimantDesignation($record)))
                    ->state(fn (ExpenseClaim $record): string => (string) app(ExpenseClaimService::class)->claimantDesignation($record)),
                TextEntry::make('center.name')->label('Center'),
                TextEntry::make('expense_date')
                    ->label('Expense Date')
                    ->visible(fn (ExpenseClaim $record): bool => $record->items->count() === 1)
                    ->state(fn (ExpenseClaim $record): string => $record->items->first()?->expense_date?->format('d M Y') ?: '—'),
                TextEntry::make('expense_category')
                    ->label('Category')
                    ->visible(fn (ExpenseClaim $record): bool => $record->items->count() === 1)
                    ->state(fn (ExpenseClaim $record): string => self::itemCategory($record->items->first())),
                TextEntry::make('payment_type')
                    ->label('Payment Type')
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => $record->displayPaymentTypeLabel()),
                TextEntry::make('vendor.name')
                    ->label(fn (ExpenseClaim $record): string => $record->usesCenterWallet() || $record->wasSettledFromWallet()
                        ? 'Center Wallet'
                        : 'Vendor')
                    ->state(fn (ExpenseClaim $record): string => $record->cardPayeeName()),
                TextEntry::make('total_amount')
                    ->label('Expense Amount')
                    ->formatStateUsing(fn ($state): string => '₹'.number_format((float) $state, 2)),
                TextEntry::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (ExpenseClaim $record): string => $record->displayStatus()),
                TextEntry::make('expense_description')
                    ->label('Expense Description')
                    ->columnSpanFull()
                    ->visible(fn (ExpenseClaim $record): bool => $record->items->count() === 1 && filled($record->items->first()?->description))
                    ->state(fn (ExpenseClaim $record): string => (string) $record->items->first()?->description),
                TextEntry::make('pending_with')
                    ->label('Pending With')
                    ->visible(fn (ExpenseClaim $record): bool => self::isPending($record) && filled(self::pendingWith($record)))
                    ->state(fn (ExpenseClaim $record): string => self::pendingWith($record)),
                TextEntry::make('pending_since')
                    ->label('Pending Since')
                    ->visible(fn (ExpenseClaim $record): bool => self::isPending($record) && filled(self::reminderPayload($record)['pending_since_label'] ?? null))
                    ->state(fn (ExpenseClaim $record): string => (string) (self::reminderPayload($record)['pending_since_label'] ?? '')),
                TextEntry::make('rejection_remarks')
                    ->label('Rejection Remarks')
                    ->columnSpanFull()
                    ->visible(fn (ExpenseClaim $record): bool => self::isRejected($record) && filled($record->rejection_remarks))
                    ->state(fn (ExpenseClaim $record): string => (string) $record->rejection_remarks),
                TextEntry::make('items_summary')
                    ->label('Expense Items')
                    ->visible(fn (ExpenseClaim $record): bool => $record->items->count() > 1)
                    ->state(fn (ExpenseClaim $record): string => $record->items->map(function ($item): string {
                        $distance = $item->travel_mode === 'self' && $item->recorded_km !== null
                            ? ' · '.$item->recorded_km.' recorded km · ₹'.$item->km_rate.'/km'
                            : '';

                        return sprintf(
                            '%s · %s · ₹%s · %s%s',
                            $item->expense_date?->format('d M Y'),
                            self::itemCategory($item),
                            number_format((float) $item->amount, 2),
                            $item->description,
                            $distance,
                        );
                    })->join("\n"))
                    ->columnSpanFull(),
            ]),
            Section::make('Bank Details')
                ->columns(3)
                ->visible(fn (ExpenseClaim $record): bool => self::hasBankDetails($record))
                ->schema([
                    TextEntry::make('vendor_bank_holder')
                        ->label('Vendor account holder')
                        ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_account_holder)
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_account_holder)),
                    TextEntry::make('vendor_bank_name')
                        ->label('Vendor bank')
                        ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_name)
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_name)),
                    TextEntry::make('vendor_bank_account')
                        ->label('Vendor account number')
                        ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_account_number)
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_account_number)),
                    TextEntry::make('vendor_bank_ifsc')
                        ->label('Vendor IFSC')
                        ->state(fn (ExpenseClaim $record): ?string => $record->vendor?->bank_ifsc)
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->vendor?->bank_ifsc)),
                    TextEntry::make('employee_bank_holder')
                        ->label('Employee account holder')
                        ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->account_holder_name)
                        ->visible(fn (ExpenseClaim $record): bool => filled(self::employeeBank($record)?->account_holder_name)),
                    TextEntry::make('employee_bank_name')
                        ->label('Employee bank')
                        ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->bank_name)
                        ->visible(fn (ExpenseClaim $record): bool => filled(self::employeeBank($record)?->bank_name)),
                    TextEntry::make('employee_bank_account')
                        ->label('Employee account number')
                        ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->account_number)
                        ->visible(fn (ExpenseClaim $record): bool => filled(self::employeeBank($record)?->account_number)),
                    TextEntry::make('employee_bank_ifsc')
                        ->label('Employee IFSC')
                        ->state(fn (ExpenseClaim $record): ?string => self::employeeBank($record)?->ifsc_code)
                        ->visible(fn (ExpenseClaim $record): bool => filled(self::employeeBank($record)?->ifsc_code)),
                ]),
            Section::make('Supporting Documents')
                ->columnSpanFull()
                ->visible(fn (ExpenseClaim $record): bool => self::receiptCards($record)['receipts'] !== [])
                ->schema([
                    ViewEntry::make('expense_receipts')
                        ->hiddenLabel()
                        ->view('filament.expenses.receipts')
                        ->state(fn (ExpenseClaim $record): array => self::receiptCards($record)),
                ]),
            Section::make('Payment Details')
                ->columns(3)
                ->visible(fn (ExpenseClaim $record): bool => self::paymentCompleted($record))
                ->schema([
                    TextEntry::make('payment_reference')
                        ->label('Pay ID')
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->tablePayId()) && $record->tablePayId() !== '—')
                        ->state(fn (ExpenseClaim $record): string => $record->tablePayId()),
                    TextEntry::make('payment.paid_on')
                        ->label('Payment Date')
                        ->state(fn (ExpenseClaim $record): ?string => $record->payment?->paid_on?->format('d M Y')
                            ?: $record->wallet_settled_at?->timezone('Asia/Kolkata')->format('d M Y'))
                        ->visible(fn (ExpenseClaim $record): bool => $record->payment?->paid_on !== null || $record->wallet_settled_at !== null),
                    TextEntry::make('payment.payment_mode')
                        ->label('Payment Mode')
                        ->state(fn (ExpenseClaim $record): string => $record->payment?->payment_mode
                            ? ExpenseClaimService::paymentModeLabel((string) $record->payment->payment_mode)
                            : ($record->wasSettledFromWallet() ? 'Wallet' : $record->displayPaymentTypeLabel())),
                    TextEntry::make('payment.reference_number')
                        ->label('UTR / Transaction Reference')
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->payment?->reference_number))
                        ->state(fn (ExpenseClaim $record): string => (string) $record->payment?->reference_number),
                    TextEntry::make('payment.amount')
                        ->label('Paid Amount')
                        ->state(fn (ExpenseClaim $record): string => '₹'.number_format((float) ($record->payment?->amount ?? $record->total_amount), 2)),
                    TextEntry::make('payment.paid_by_name')
                        ->label('Paid By')
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->payment?->paid_by_name))
                        ->state(fn (ExpenseClaim $record): string => (string) $record->payment?->paid_by_name),
                    TextEntry::make('payment.attachment_name')
                        ->label('Payment Proof')
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->payment?->attachment_name))
                        ->state(fn (ExpenseClaim $record): string => (string) $record->payment?->attachment_name),
                    TextEntry::make('payment.remarks')
                        ->label('Payment Remarks')
                        ->columnSpanFull()
                        ->visible(fn (ExpenseClaim $record): bool => filled($record->payment?->remarks))
                        ->state(fn (ExpenseClaim $record): string => (string) $record->payment?->remarks),
                ]),
            Section::make('Reminder History')
                ->collapsed()
                ->columnSpanFull()
                ->visible(fn (ExpenseClaim $record): bool => (self::reminderPayload($record)['history'] ?? []) !== [])
                ->schema([
                    TextEntry::make('last_reminder_sent')
                        ->label('Last Reminder Sent')
                        ->visible(fn (ExpenseClaim $record): bool => filled(self::reminderPayload($record)['last_reminder_label'] ?? null))
                        ->state(fn (ExpenseClaim $record): string => (string) self::reminderPayload($record)['last_reminder_label']),
                    TextEntry::make('reminder_history')
                        ->hiddenLabel()
                        ->state(function (ExpenseClaim $record): string {
                            $history = self::reminderPayload($record)['history'] ?? [];

                            return collect($history)->map(function (array $row): string {
                                $when = trim((string) ($row['sent_label'] ?? ''));
                                $sender = trim((string) ($row['sender'] ?? ''));
                                $recipient = trim((string) ($row['recipient'] ?? ''));
                                $stage = trim((string) ($row['stage_label'] ?? ''));
                                $people = trim($sender.($sender !== '' && $recipient !== '' ? ' → ' : '').$recipient);

                                return trim($when.($when !== '' && $people !== '' ? ' · ' : '').$people.($stage !== '' ? ' · '.$stage : ''));
                            })->filter()->implode("\n");
                        }),
                ]),
            Section::make('Approval History')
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

    private static function paymentCompleted(ExpenseClaim $record): bool
    {
        $record->loadMissing('payment');

        return $record->isFullyPaid() || $record->payment !== null;
    }

    private static function isRejected(ExpenseClaim $record): bool
    {
        return $record->status === \App\Enums\ExpenseClaimStatus::Rejected;
    }

    private static function isPending(ExpenseClaim $record): bool
    {
        return ! self::isRejected($record) && ! self::paymentCompleted($record);
    }

    /**
     * @return array<string, mixed>
     */
    private static function reminderPayload(ExpenseClaim $record): array
    {
        return app(ExpenseReminderService::class)->payload(
            auth()->user() instanceof User ? auth()->user() : null,
            $record,
        );
    }

    private static function pendingWith(ExpenseClaim $record): string
    {
        $payload = self::reminderPayload($record);
        $role = trim((string) ($payload['pending_with_role'] ?? ''));
        $user = trim((string) ($payload['pending_with_user'] ?? ''));
        if ($role !== '' || $user !== '') {
            if ($role !== '' && strcasecmp($role, $user) === 0) {
                return $role;
            }

            return trim($role.($role !== '' && $user !== '' ? ' · ' : '').$user);
        }

        return trim((string) app(ExpenseClaimService::class)->pendingWithText($record));
    }

    private static function itemCategory(mixed $item): string
    {
        if (! $item instanceof ExpenseItem) {
            return '—';
        }

        return match ($item->travel_mode) {
            'self' => 'Self Travelling',
            'public' => 'Public Transport',
            default => $item->typeLabel(),
        };
    }

    private static function hasBankDetails(ExpenseClaim $record): bool
    {
        $record->loadMissing('vendor');
        $employeeBank = self::employeeBank($record);

        return filled($record->vendor?->bank_account_holder)
            || filled($record->vendor?->bank_name)
            || filled($record->vendor?->bank_account_number)
            || filled($record->vendor?->bank_ifsc)
            || $employeeBank !== null;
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
