<?php

namespace App\Filament\Pages;

use App\Models\AssetRepair;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetRepairPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Repair & Maintenance';

    protected static ?string $title = 'Repair & Maintenance';

    protected static ?string $slug = 'assets/repair';

    protected string $view = 'filament.pages.assets-repair';

    public ?int $asset_id = null;

    public string $problem = '';

    public string $vendor = '';

    public ?string $estimated_cost = null;

    public bool $create_expense = false;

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

    public function reportRepair(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->reportRepair($user, [
                'asset_id' => $this->asset_id,
                'problem' => $this->problem,
                'vendor' => $this->vendor ?: null,
                'estimated_cost' => $this->estimated_cost,
                'create_expense' => $this->create_expense,
            ]);
            $this->problem = '';
            $this->message = 'Repair reported.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function advanceRepair(int $repairId, string $status): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->advanceRepair($user, AssetRepair::query()->findOrFail($repairId), $status, $status === 'verified_working' ? 'working' : null);
            $this->message = 'Repair status updated.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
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
            'records' => $service->repairs($user),
            'assets' => $service->records($user),
            'can_manage' => app(AssetAccessService::class)->canManageRegister($user) || $user->isEmployeeUser(),
            'note' => 'Repair expenses use the existing Expenses approval workflow. A separate payment process is not created.',
        ];
    }
}
