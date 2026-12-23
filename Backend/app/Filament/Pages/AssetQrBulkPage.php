<?php

namespace App\Filament\Pages;

use App\Models\Asset;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetQrBulkPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Bulk Asset QR Stickers';

    protected static ?string $slug = 'assets/qr-bulk';

    protected string $view = 'filament.pages.assets-qr-bulk';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $service = app(AssetService::class);
        $stickers = [];
        foreach ($service->records($user) as $card) {
            if (($card['tracking_mode'] ?? '') !== 'individual') {
                continue;
            }
            $asset = Asset::query()->find($card['id']);
            if ($asset instanceof Asset) {
                $stickers[] = $service->qr($user, $asset);
            }
        }

        return ['stickers' => $stickers];
    }
}
