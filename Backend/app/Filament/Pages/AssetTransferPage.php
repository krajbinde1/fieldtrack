<?php

namespace App\Filament\Pages;

use App\Models\AssetTransfer;
use App\Models\Center;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetTransferPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Asset Transfer';

    protected static ?string $title = 'Asset Transfer';

    protected static ?string $slug = 'assets/transfer';

    protected string $view = 'filament.pages.assets-transfer';

    public ?int $asset_id = null;

    public ?int $destination_center_id = null;

    public int $quantity = 1;

    public string $reason = '';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user);
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function requestTransfer(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->requestTransfer($user, [
                'asset_id' => $this->asset_id,
                'destination_center_id' => $this->destination_center_id,
                'quantity' => $this->quantity,
                'reason' => $this->reason,
            ]);
            $this->message = 'Transfer requested.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function reviewTransfer(int $transferId, string $result): void
    {
        $this->runTransfer($transferId, fn (User $user, AssetTransfer $transfer) => app(AssetService::class)->reviewTransfer($user, $transfer, $result));
    }

    public function dispatchTransfer(int $transferId): void
    {
        $this->runTransfer($transferId, fn (User $user, AssetTransfer $transfer) => app(AssetService::class)->dispatchTransfer($user, $transfer));
    }

    public function receiveTransfer(int $transferId): void
    {
        $this->runTransfer($transferId, fn (User $user, AssetTransfer $transfer) => app(AssetService::class)->receiveTransfer($user, $transfer));
    }

    public function cancelTransfer(int $transferId): void
    {
        $this->runTransfer($transferId, fn (User $user, AssetTransfer $transfer) => app(AssetService::class)->cancelTransfer($user, $transfer, 'Cancelled from Asset Transfer'));
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return [];
        }

        $service = app(AssetService::class);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'records' => $service->transfers($user),
            'assets' => $service->records($user),
            'centres' => Center::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'can_request' => $user->isCenterManager() || $user->isAdmin(),
            'can_approve' => app(AssetAccessService::class)->canApprove($user),
        ];
    }

    private function runTransfer(int $transferId, callable $callback): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            $callback($user, AssetTransfer::query()->findOrFail($transferId));
            $this->message = 'Transfer updated.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }
}
