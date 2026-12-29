<?php

namespace App\Filament\Pages;

use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\AccountDeletionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class AccountDeletionRequests extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Account Deletion Requests';

    protected static ?string $title = 'Account Deletion Requests';

    protected static ?string $slug = 'account-deletion-requests';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.pages.account-deletion-requests';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AccountDeletionRequest::query()->with('user')->latest())
            ->columns([
                TextColumn::make('login_id')->label('Login ID')->searchable(),
                TextColumn::make('channel')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('identity_verified_at')->label('Identity checked')->dateTime()->placeholder('Not matched'),
                TextColumn::make('decision_reason')->label('Decision reason')->limit(40)->placeholder('—'),
                TextColumn::make('statement')->limit(40)->placeholder('—'),
                TextColumn::make('created_at')->dateTime(),
            ])
            ->recordActions([
                Action::make('history')
                    ->label('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->modalHeading('Request history')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn (AccountDeletionRequest $record) => view('filament.pages.account-deletion-history', [
                        'events' => $record->events()->with('actor')->get(),
                    ])),
                Action::make('approveDeactivation')
                    ->label('Deactivate login')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (AccountDeletionRequest $record): bool => $record->status === AccountDeletionRequest::STATUS_PENDING_REVIEW)
                    ->schema([
                        Textarea::make('reason')
                            ->label('Reason')
                            ->required()
                            ->maxLength(1000)
                            ->helperText('This deactivates the login and revokes its sessions and device tokens. It does not delete payroll, attendance, route, or financial records, and it does not complete account deletion.'),
                    ])
                    ->action(function (AccountDeletionRequest $record, array $data): void {
                        $this->decide(fn () => app(AccountDeletionService::class)->approveDeactivation(
                            $record,
                            $this->admin(),
                            (string) ($data['reason'] ?? ''),
                        ), 'Login deactivated. Account deletion is not complete.');
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->color('gray')
                    ->visible(fn (AccountDeletionRequest $record): bool => in_array($record->status, [
                        AccountDeletionRequest::STATUS_PENDING_REVIEW,
                        AccountDeletionRequest::STATUS_IDENTITY_UNVERIFIED,
                    ], true))
                    ->schema([
                        Textarea::make('reason')->label('Reason')->required()->maxLength(1000),
                    ])
                    ->action(function (AccountDeletionRequest $record, array $data): void {
                        $this->decide(fn () => app(AccountDeletionService::class)->reject(
                            $record,
                            $this->admin(),
                            (string) ($data['reason'] ?? ''),
                        ), 'Request rejected.');
                    }),
            ]);
    }

    private function admin(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isAdmin(), 403);

        return $user;
    }

    private function decide(callable $callback, string $title): void
    {
        try {
            $callback();
            Notification::make()->title($title)->success()->send();
        } catch (ValidationException $exception) {
            Notification::make()
                ->title(collect($exception->errors())->flatten()->first() ?: 'The request could not be decided.')
                ->danger()
                ->send();
        }
    }
}
