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

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user);
    }

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        if (request()->filled('token')) {
            $found = app(AssetService::class)->findByToken($user, (string) request()->query('token'));
            $this->asset = Asset::query()->findOrFail((int) ($found['asset']['id'] ?? 0));

            return;
        }
        if (request()->filled('asset')) {
            $this->asset = Asset::query()->findOrFail((int) request()->query('asset'));
        }
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        if (! $this->asset instanceof Asset) {
            return [];
        }

        return app(AssetService::class)->qr($user, $this->asset);
    }
}
