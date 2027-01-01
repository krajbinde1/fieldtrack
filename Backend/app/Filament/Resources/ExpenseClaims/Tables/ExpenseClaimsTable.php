<?php

namespace App\Filament\Resources\ExpenseClaims\Tables;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Filament\Resources\ExpenseClaims\Actions\CompleteExpensePaymentAction;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Support\EmployeeSelect;
use App\Models\ExpenseClaim;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Expenses\ExpenseReminderService;
use App\Services\OrganizationAccessService;
use App\Support\ExpensePaymentReference;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class ExpenseClaimsTable
{
    public static function configure(Table $table): Table
    {
        $user = auth()->user();
        $access = app(OrganizationAccessService::class);
        $isFinance = $user?->isFinanceTeam() === true;

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('index')
                    ->label('Sr. No.')
                    ->rowIndex()
                    ->width('4.5rem')
                    ->alignCenter(),
                TextColumn::make('payment_reference')
                    ->label('Pay ID')
                    ->state(fn (ExpenseClaim $record): string => $record->tablePayId())
                    ->width('9.5rem')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return self::applyManagementSearch($query, $search);
                    }),
                TextColumn::make('vendor.name')
                    ->label('Vendor Name')
                    ->state(fn (ExpenseClaim $record): string => $record->tableVendorName())
                    ->weight('semibold')
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('vendor', fn (Builder $vendor) => $vendor->where('name', 'like', '%'.$search.'%'));
                    }),
                TextColumn::make('payment_type')
                    ->label('Payment Type')
                    ->state(fn (ExpenseClaim $record): string => $record->tablePaymentTypeLabel())
                    ->wrap(),
                TextColumn::make('expense_classification')
                    ->label('Expense Type')
                    ->state(fn (ExpenseClaim $record): string => $record->tableExpenseTypeLabel()),
                TextColumn::make('description')
                    ->label('Description')
                    ->state(fn (ExpenseClaim $record): string => $record->tableDescription())
                    ->wrap()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('items', fn (Builder $items) => $items->where('description', 'like', '%'.$search.'%'));
                    }),
                TextColumn::make('center.name')
                    ->label('Center')
                    ->searchable()
                    ->wrap(),
                TextColumn::make('total_amount')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => Money::inrIndian($state))
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (ExpenseClaim $record): string => $isFinance
                        ? $record->financeListStatus()
                        : $record->displayStatus())
                    ->color(fn (ExpenseClaim $record): ?string => $isFinance
                        ? $record->financeListStatusColor()
                        : null),
            ])
            ->filters([
                SelectFilter::make('center_id')
                    ->label('Center')
                    ->relationship(
                        'center',
                        'name',
                        fn ($query) => $user
                            ? app(AdminCenterContext::class)->scopeCenters($access->centerQuery($user), $user)
                            : $query->whereRaw('1 = 0'),
                    )
                    ->searchable()
                    ->preload(),
                SelectFilter::make('employee_id')
                    ->label('Employee')
                    ->relationship(
                        'employee',
                        'full_name',
                        fn ($query) => app(AdminCenterContext::class)->scopeEmployees($query),
                    )
                    ->tap(fn (SelectFilter $filter) => EmployeeSelect::applyRelationshipFilter($filter))
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')->options(collect(ExpenseClaimStatus::cases())->mapWithKeys(fn (ExpenseClaimStatus $status) => [$status->value => $status->label()])->all()),
                SelectFilter::make('payment_status')->options(collect(ExpensePaymentStatus::cases())->mapWithKeys(fn (ExpensePaymentStatus $status) => [$status->value => $status->label()])->all()),
                SelectFilter::make('expense_classification')
                    ->label('Expense Type')
                    ->options(collect(ExpenseClassification::cases())->mapWithKeys(fn (ExpenseClassification $c) => [$c->value => $c->label()])->all()),
                SelectFilter::make('payment_type')
                    ->label('Payment Type')
                    ->options(collect(ExpensePaymentType::cases())->mapWithKeys(fn (ExpensePaymentType $t) => [$t->value => $t->label()])->all()),
                SelectFilter::make('vendor_id')
                    ->label('Vendor')
                    ->relationship('vendor', 'name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('type')
                    ->label('Type')
                    ->options(ExpenseType::options())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('items', fn (Builder $items) => $items->where('type', $data['value']))
                        : $query),
                Filter::make('expense_date')
                    ->schema([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('to')->label('To'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when($data['from'] ?? null, fn (Builder $query, $date) => $query->whereHas('items', fn (Builder $items) => $items->whereDate('expense_date', '>=', $date)))
                            ->when($data['to'] ?? null, fn (Builder $query, $date) => $query->whereHas('items', fn (Builder $items) => $items->whereDate('expense_date', '<=', $date)));
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Edit Draft')
                    ->visible(fn (ExpenseClaim $record): bool => ExpenseClaimResource::canEditDraft($record)),
                ViewAction::make(),
                CompleteExpensePaymentAction::make(),
                Action::make('sendReminder')
                    ->label('Send Reminder')
                    ->icon('heroicon-o-bell')
                    ->iconButton()
                    ->outlined()
                    ->color('gray')
                    ->tooltip('Send Reminder')
                    ->requiresConfirmation()
                    ->modalHeading('Send Reminder')
                    ->modalDescription('Send a reminder for this pending expense?')
                    ->modalSubmitActionLabel('Send Reminder')
                    ->visible(function (ExpenseClaim $record): bool {
                        $user = auth()->user();

                        return $user instanceof User
                            && app(ExpenseReminderService::class)->canSend($user, $record);
                    })
                    ->action(function (ExpenseClaim $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);
                        try {
                            $result = app(ExpenseReminderService::class)->send($user, $record);
                            Notification::make()->title($result['message'])->success()->send();
                        } catch (ValidationException|HttpException $exception) {
                            $message = $exception instanceof ValidationException
                                ? (collect($exception->errors())->flatten()->first() ?: $exception->getMessage())
                                : $exception->getMessage();
                            Notification::make()->title($message)->danger()->send();
                        }
                    }),
            ]);
    }

    private static function applyManagementSearch(Builder $query, string $search): Builder
    {
        $like = '%'.$search.'%';

        return $query->where(function (Builder $inner) use ($like): void {
            $inner->where('claim_number', 'like', $like)
                ->orWhereHas('vendor', fn (Builder $vendor) => $vendor->where('name', 'like', $like))
                ->orWhereHas('items', fn (Builder $items) => $items->where('description', 'like', $like));

            if (ExpensePaymentReference::enabled() || Schema::hasColumn('expense_claims', 'payment_reference')) {
                $inner->orWhere('payment_reference', 'like', $like);
            }
            if (Schema::hasColumn('expense_payments', 'payment_reference')) {
                $inner->orWhereHas('payment', fn (Builder $payment) => $payment->where('payment_reference', 'like', $like));
            }
        });
    }
}
