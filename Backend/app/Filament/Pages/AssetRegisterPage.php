<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HighlightsAdminNavigation;
use App\Models\AssetCategory;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetRegisterPage extends Page
{
    use HighlightsAdminNavigation;

    /**
     * @return list<string>
     */
    public static function adminNavigationActivePaths(): array
    {
        return [
            'admin/assets',
            'admin/assets/register',
            'admin/assets/allocation',
            'admin/assets/transfer',
            'admin/assets/repair',
            'admin/assets/verification',
            'admin/assets/reports',
            'admin/assets/qr',
            'admin/assets/qr-bulk',
        ];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Asset Register';

    protected static ?string $title = 'Asset Register';

    protected static ?string $slug = 'assets/register';

    protected string $view = 'filament.pages.assets-register';

    public string $search = '';

    public ?int $center_id = null;

    public ?int $asset_category_id = null;

    public ?int $asset_location_id = null;

    public string $condition = '';

    public ?int $scheme_id = null;

    public string $allocation_status = '';

    public string $category_name = '';

    public ?int $category_edit_id = null;

    public string $location_type = 'classroom';

    public string $location_name = '';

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

    public function saveCategory(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            if ($this->category_edit_id) {
                app(AssetService::class)->updateCategory($user, AssetCategory::query()->findOrFail($this->category_edit_id), [
                    'name' => $this->category_name,
                ]);
                $this->message = 'Asset category updated.';
            } else {
                app(AssetService::class)->createCategory($user, $this->category_name);
                $this->message = 'Asset category saved.';
            }
            $this->reset(['category_name', 'category_edit_id']);
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function editCategory(int $id): void
    {
        $category = AssetCategory::query()->findOrFail($id);
        $this->category_edit_id = $category->id;
        $this->category_name = $category->name;
    }

    public function deactivateCategory(int $id): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        app(AssetService::class)->updateCategory($user, AssetCategory::query()->findOrFail($id), ['is_active' => false]);
        $this->message = 'Asset category deactivated.';
    }

    public function saveLocation(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->saveLocation($user, [
                'center_id' => $this->center_id,
                'location_type' => $this->location_type,
                'name' => $this->location_name,
            ]);
            $this->location_name = '';
            $this->message = 'Location saved.';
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

        $filters = array_filter([
            'search' => $this->search,
            'scheme_id' => $this->scheme_id,
            'center_id' => $this->center_id,
            'asset_category_id' => $this->asset_category_id,
            'asset_location_id' => $this->asset_location_id,
            'condition' => $this->condition,
            'allocation_status' => $this->allocation_status,
        ], fn ($value) => $value !== null && $value !== '');
        $data = app(AssetService::class)->dashboard($user, $filters);
        $data['assets'] = app(AssetService::class)->records($user, $filters);
        $centres = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id', 'name', 'scheme_id']);
        $data['centres'] = $centres;
        $data['projects'] = \App\Models\Scheme::query()->whereIn('id', $centres->pluck('scheme_id')->filter()->unique())->orderBy('name')->get(['id', 'name']);
        $assets = collect($data['assets']);
        $verificationCenterIds = $this->center_id
            ? [$this->center_id]
            : ($this->scheme_id
                ? $centres->where('scheme_id', $this->scheme_id)->pluck('id')->all()
                : $centres->pluck('id')->all());
        $data['summary'] = [
            'Total assets' => $assets->count(),
            'Total quantity' => $data['metrics']['total_units'] ?? 0,
            'Available assets' => $assets->where('allocation_status', 'available')->count(),
            'Allocated assets' => $assets->where('allocation_status', 'allocated')->count(),
            'Assets under repair' => $assets->where('condition', 'under_repair')->count(),
            'Assets requiring verification' => \App\Models\Asset::query()
                ->whereIn('center_id', $verificationCenterIds ?: [0])
                ->where('lifecycle', 'active')
                ->whereNull('last_verified_at')
                ->count(),
        ];
        $data['can_manage'] = app(AssetAccessService::class)->canRegister($user);
        $data['can_configure'] = app(AssetAccessService::class)->canConfigure($user);
        $data['can_manage_locations'] = app(AssetAccessService::class)->canManageLocations($user);

        return $data;
    }
}
