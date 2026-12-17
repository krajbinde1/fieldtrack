<?php

namespace App\Filament\Pages;

use App\Models\AccountDeletionRequest;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class AccountDeletionRequests extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Account Deletion Requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static ?string $title = 'Account Deletion Requests';

    protected static ?string $slug = 'account-deletion-requests';

    protected string $view = 'filament.pages.account-deletion-requests';

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AccountDeletionRequest::query()->latest())
            ->columns([
                TextColumn::make('login_id')->label('Login ID')->searchable(),
                TextColumn::make('channel')->label('Channel'),
                TextColumn::make('status')->badge(),
                TextColumn::make('statement')->label('Note')->wrap()->placeholder('—'),
                TextColumn::make('created_at')->label('Submitted')->dateTime(),
            ])
            ->paginated([25, 50]);
    }
}
