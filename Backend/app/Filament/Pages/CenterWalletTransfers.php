<?php

namespace App\Filament\Pages;

use App\Models\CenterWalletFundTransfer;
use App\Models\User;
use App\Services\Wallets\WalletService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class CenterWalletTransfers extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|\UnitEnum|null $navigationGroup = 'Finance Management';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Fund Transfer History';

    protected static ?string $title = 'Fund Transfer History';

    protected static ?string $slug = 'center-wallets/transfers';

    protected string $view = 'filament.pages.center-wallet-transfers';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager());
    }

    /**
     * @return list<CenterWalletFundTransfer>
     */
    public function transfers(): array
    {
        $ids = app(WalletService::class)->visibleQuery(auth()->user())->pluck('center_id');

        return CenterWalletFundTransfer::query()
            ->with(['center.scheme', 'centerManager', 'transaction'])
            ->whereIn('center_id', $ids->isEmpty() ? [-1] : $ids)
            ->latest('id')
            ->limit(300)
            ->get()
            ->all();
    }
}
