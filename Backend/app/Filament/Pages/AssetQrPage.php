<?php

namespace App\Filament\Pages;

use App\Models\Asset;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetQrPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Asset QR Code';

    protected static ?string $slug = 'assets/qr';

    protected string $view = 'filament.pages.assets-qr';

    public ?Asset $asset = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function mount(): void
    {
        $this->asset = Asset::query()->findOrFail((int) request()->query('asset'));
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->asset instanceof Asset, 403);

        return app(AssetService::class)->qr($user, $this->asset);
    }
}
