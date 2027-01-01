<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CenterWalletReports extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Wallet Reports';

    protected static ?string $title = 'Wallet Reports';

    protected static ?string $slug = 'center-wallets/reports';

    protected string $view = 'filament.pages.center-wallet-reports';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isDirector());
    }

    /**
     * @return array<string, mixed>
     */
    public function report(): array
    {
        return app(WalletService::class)->dashboard(auth()->user());
    }
}
