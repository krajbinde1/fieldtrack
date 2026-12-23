<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetRegisterPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Asset Register';

    protected static ?string $title = 'Asset Register';

    protected static ?string $slug = 'assets/register';

    protected string $view = 'filament.pages.assets-register';

    public ?int $center_id = null;

    public ?int $asset_category_id = null;

    public string $tracking_mode = 'individual';

    public string $name = '';

    public string $brand = '';

    public string $model = '';

    public string $serial_number = '';

    public int $quantity = 1;

    public string $location = '';

    public ?string $purchased_on = null;

    public ?string $purchase_amount = null;

    public string $supplier = '';

    public ?string $warranty_expires_on = null;

    public string $condition = 'working';

    public string $remarks = '';

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }

    public function registerAsset(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->register($user, [
                'center_id' => $this->center_id,
                'asset_category_id' => $this->asset_category_id,
                'tracking_mode' => $this->tracking_mode,
                'name' => $this->name,
                'brand' => $this->brand ?: null,
                'model' => $this->model ?: null,
                'serial_number' => $this->serial_number ?: null,
                'quantity' => $this->quantity,
                'location' => $this->location ?: null,
                'purchased_on' => $this->purchased_on,
                'purchase_amount' => $this->purchase_amount,
                'supplier' => $this->supplier ?: null,
                'warranty_expires_on' => $this->warranty_expires_on,
                'condition' => $this->condition,
                'remarks' => $this->remarks ?: null,
            ]);
            $this->reset(['name', 'brand', 'model', 'serial_number', 'location', 'supplier', 'remarks']);
            $this->quantity = 1;
            $this->message = 'Asset registered.';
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

        $data = app(AssetService::class)->dashboard($user);
        $data['centres'] = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id', 'name']);
        $data['can_manage'] = app(AssetAccessService::class)->canManageRegister($user);

        return $data;
    }
}
