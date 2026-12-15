<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\CenterWalletOverview;
use App\Models\User;
use App\Services\Wallets\WalletService;
use Filament\Widgets\Widget;

class CenterWalletSummaryWidget extends Widget
{
    protected string $view = 'filament.widgets.center-wallet-summary-widget';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->isAdmin() || $user->isDirector() || $user->isCenterCoordinator() || $user->isCenterManager());
    }

    /**
     * @return array<string, mixed>
     */
    public function wallet(): array
    {
        $summary = app(WalletService::class)->dashboard(auth()->user());

        return $summary + [
            'url' => CenterWalletOverview::getUrl(),
        ];
    }
}
