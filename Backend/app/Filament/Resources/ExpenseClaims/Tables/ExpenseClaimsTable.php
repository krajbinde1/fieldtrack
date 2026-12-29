<?php

namespace App\Filament\Resources\ExpenseClaims\Tables;

use App\Enums\ExpenseClaimStatus;
use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Support\EmployeeSelect;
use App\Models\ExpenseClaim;
use App\Services\AdminCenterContext;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\OrganizationAccessService;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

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
                TextColumn::make('claim_number')->label('Claim')->searchable(),
                TextColumn::make('employee.full_name')
                    ->label('Employee')
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => filled($state) ? (string) $state : (string) ($record->createdBy?->name ?? '—'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('employee_designation')
                    ->label('Designation')
                    ->state(fn (ExpenseClaim $record): string => app(ExpenseClaimService::class)->claimantDesignation($record) ?: '—')
                    ->toggleable(),
                TextColumn::make('center.name')->label('Center')->searchable(),
                TextColumn::make('total_amount')
                    ->label('Amount')
                    ->formatStateUsing(fn ($state): string => '₹'.number_format((float) $state, 2))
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
                TextColumn::make('pending_with')
                    ->label('Pending With')
                    ->visible(! $isFinance)
                    ->state(fn (ExpenseClaim $record): string => app(ExpenseClaimService::class)->pendingWithText($record) ?? '—'),
                TextColumn::make('expense_classification')
                    ->label('Expense Type')
                    ->formatStateUsing(fn ($state): string => $state instanceof ExpenseClassification ? $state->label() : (string) ($state ?? '—'))
                    ->toggleable(),
                TextColumn::make('payment_type')
                    ->label('Payment Type')
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => $record->displayPaymentTypeLabel()),
                TextColumn::make('vendor.name')->label('Vendor')->toggleable(),
                TextColumn::make('payment_status')
                    ->label('Payment')
                    ->visible(! $isFinance)
                    ->formatStateUsing(fn ($state, ExpenseClaim $record): string => $record->paymentStatusLabel()),
                TextColumn::make('submitted_at')->dateTime('d M Y')->sortable(),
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
            ]);
    }
}
