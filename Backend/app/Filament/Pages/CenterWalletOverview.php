<?php

namespace App\Filament\Pages;

use App\Models\CenterWallet;
use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CenterWalletOverview extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Center Wallet';

    protected static ?string $title = 'Center Wallet';

    protected static ?string $slug = 'center-wallets';

    protected string $view = 'filament.pages.center-wallet-overview';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager() || $user->isFinanceTeam());
    }

    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [
            static::getRouteName(),
            AddCenterWalletFunds::getRouteName(),
            CenterWalletTransfers::getRouteName(),
            CenterWalletReturns::getRouteName(),
            CenterWalletLedger::getRouteName(),
            CenterWalletReports::getRouteName(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => app(WalletService::class)->visibleQuery(auth()->user()))
            ->columns([
                TextColumn::make('center.scheme.name')->label('Project'),
                TextColumn::make('center.name')->label('Center')->searchable(),
                TextColumn::make('manager')->label('Center Manager')->state(fn (CenterWallet $record): string => (string) (app(WalletService::class)->summary($record)['center_manager_name'] ?? '—')),
                TextColumn::make('opening')->label('Opening Balance')->state(fn (CenterWallet $record): string => $this->money($record, 'opening_balance')),
                TextColumn::make('credit')->label('Total Credit')->state(fn (CenterWallet $record): string => $this->money($record, 'total_credit')),
                TextColumn::make('debit')->label('Total Debit')->state(fn (CenterWallet $record): string => $this->money($record, 'total_debit')),
                TextColumn::make('pending')->label('Pending Expenses')->state(fn (CenterWallet $record): string => $this->money($record, 'pending_expenses')),
                TextColumn::make('balance')->label('Current Balance')->state(fn (CenterWallet $record): string => $this->money($record, 'current_balance')),
                TextColumn::make('available')->label('Available Balance')->state(fn (CenterWallet $record): string => $this->money($record, 'available_balance')),
                TextColumn::make('last')->label('Last Transaction')->state(fn (CenterWallet $record): string => (string) (app(WalletService::class)->summary($record)['last_transaction_date'] ?? '—')),
            ])
            ->recordActions([
                Action::make('ledger')->label('View Ledger')->url(fn (CenterWallet $record): string => CenterWalletLedger::getUrl().'?center='.$record->center_id),
                Action::make('funds')->label('Add Funds')->visible(fn (): bool => auth()->user()?->isAdmin() === true)->url(fn (CenterWallet $record): string => AddCenterWalletFunds::getUrl().'?center='.$record->center_id),
                Action::make('pdf')->label('PDF')->url(fn (CenterWallet $record): string => route('admin.wallet-ledger.pdf', $record->center_id)),
                Action::make('excel')->label('Excel')->url(fn (CenterWallet $record): string => route('admin.wallet-ledger.xlsx', $record->center_id)),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return app(WalletService::class)->dashboard(auth()->user());
    }

    private function money(CenterWallet $record, string $key): string
    {
        return '₹'.number_format((float) app(WalletService::class)->summary($record)[$key], 2);
    }
}
