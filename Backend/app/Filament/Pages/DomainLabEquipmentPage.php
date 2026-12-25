<?php

namespace App\Filament\Pages;

use App\Models\Asset;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\DomainLabEquipmentService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class DomainLabEquipmentPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Domain Lab Equipment';

    protected static ?string $title = 'Domain Lab Equipment';

    protected static ?string $slug = 'assets/domain-lab';

    protected string $view = 'filament.pages.assets-domain-lab';

    public ?int $center_id = null;

    public string $job_role = '';

    public ?int $edit_id = null;

    public int $actual_quantity = 0;

    public int $working_quantity = 0;

    public int $non_working_quantity = 0;

    public int $under_repair_quantity = 0;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canViewModule($user);
    }

    public function mount(): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }
        $centres = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id']);
        if ($centres->count() === 1) {
            $this->center_id = (int) $centres->first()->id;
        }
    }

    public function editEquipment(int $id): void
    {
        $asset = Asset::query()->findOrFail($id);
        $this->edit_id = $asset->id;
        $this->actual_quantity = (int) $asset->quantity;
        $this->working_quantity = (int) $asset->working_quantity;
        $this->non_working_quantity = (int) $asset->non_working_quantity;
        $this->under_repair_quantity = (int) $asset->under_repair_quantity;
    }

    public function updateEquipment(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $this->edit_id, 403);
        try {
            app(DomainLabEquipmentService::class)->updateQuantities($user, Asset::query()->findOrFail($this->edit_id), [
                'quantity' => $this->actual_quantity,
                'working_quantity' => $this->working_quantity,
                'non_working_quantity' => $this->non_working_quantity,
                'under_repair_quantity' => $this->under_repair_quantity,
            ]);
            $this->message = 'Quantity and condition updated.';
            $this->edit_id = null;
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
        $centres = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id', 'name']);

        return [
            'centres' => $centres,
            'hide_center_dropdown' => $centres->count() === 1,
            'job_roles' => $this->center_id ? app(DomainLabEquipmentService::class)->jobRolesForCenter($user, $this->center_id) : [],
            'rows' => app(DomainLabEquipmentService::class)->centreEquipment($user, array_filter([
                'center_id' => $this->center_id,
                'job_role' => $this->job_role,
            ])),
            'can_register' => app(AssetAccessService::class)->canRegister($user),
            'can_update_physical' => app(AssetAccessService::class)->canUpdatePhysical($user),
        ];
    }
}
