<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use App\Services\Assets\DomainLabEquipmentService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AssetRegisterCreatePage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Add Asset';

    protected static ?string $slug = 'assets/register/create';

    protected string $view = 'filament.pages.assets-register-create';

    public string $asset_kind = '';

    public ?int $center_id = null;

    public ?int $asset_category_id = null;

    public ?int $asset_location_id = null;

    public string $tracking_mode = 'individual';

    public string $name = '';

    public int $quantity = 1;

    public string $brand = '';

    public string $model = '';

    public string $serial_number = '';

    public string $serial_numbers = '';

    public string $condition = 'working';

    public int $working_quantity = 1;

    public int $non_working_quantity = 0;

    public int $under_repair_quantity = 0;

    public string $remarks = '';

    public $photo = null;

    public ?string $message = null;

    public string $job_role = '';

    public ?int $domain_lab_equipment_id = null;

    public int $required_quantity = 0;

    public int $actual_quantity = 0;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canRegister($user);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $user = auth()->user();
        $centres = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id']);
        if ($centres->count() === 1) {
            $this->center_id = (int) $centres->first()->id;
        }
        $this->asset_kind = (string) request()->query('kind', '');
    }

    public function chooseKind(string $kind): void
    {
        $this->asset_kind = $kind;
        $this->message = null;
    }

    public function updatedTrackingMode(): void
    {
        if ($this->tracking_mode === 'bulk') {
            $this->working_quantity = max(1, $this->quantity);
            $this->non_working_quantity = 0;
            $this->under_repair_quantity = 0;
        }
    }

    public function updatedQuantity(): void
    {
        if ($this->tracking_mode === 'bulk') {
            $this->working_quantity = max(1, $this->quantity);
        }
    }

    public function updatedDomainLabEquipmentId(): void
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $this->center_id || ! $this->job_role || ! $this->domain_lab_equipment_id) {
            return;
        }
        $row = collect(app(DomainLabEquipmentService::class)->approvedList($user, $this->center_id, $this->job_role))
            ->firstWhere('id', $this->domain_lab_equipment_id);
        $this->required_quantity = (int) ($row['required_quantity'] ?? 0);
        $this->name = (string) ($row['equipment_name'] ?? '');
    }

    public function registerAsset(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            if ($this->asset_kind === 'domain_lab') {
                app(DomainLabEquipmentService::class)->register($user, [
                    'center_id' => $this->center_id,
                    'job_role' => $this->job_role,
                    'domain_lab_equipment_id' => $this->domain_lab_equipment_id,
                    'asset_location_id' => $this->asset_location_id,
                    'quantity' => $this->actual_quantity,
                    'working_quantity' => $this->working_quantity,
                    'non_working_quantity' => $this->non_working_quantity,
                    'under_repair_quantity' => $this->under_repair_quantity,
                    'remarks' => $this->remarks ?: null,
                    'photo' => $this->photo instanceof TemporaryUploadedFile ? $this->photo : null,
                ], app(AssetService::class));
                $this->redirect(DomainLabEquipmentPage::getUrl());

                return;
            }

            app(AssetService::class)->register($user, [
                'center_id' => $this->center_id,
                'asset_category_id' => $this->asset_category_id,
                'asset_location_id' => $this->asset_location_id,
                'tracking_mode' => $this->tracking_mode,
                'name' => $this->name,
                'quantity' => $this->tracking_mode === 'bulk' ? $this->quantity : max(1, $this->quantity),
                'brand' => $this->brand ?: null,
                'model' => $this->model ?: null,
                'serial_number' => $this->serial_number ?: null,
                'serial_numbers' => $this->serial_numbers ?: null,
                'condition' => $this->condition,
                'working_quantity' => $this->working_quantity,
                'non_working_quantity' => $this->non_working_quantity,
                'under_repair_quantity' => $this->under_repair_quantity,
                'remarks' => $this->remarks ?: null,
                'photo' => $this->photo instanceof TemporaryUploadedFile ? $this->photo : null,
            ]);
            $this->redirect(AssetRegisterPage::getUrl());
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
        $data = app(AssetService::class)->dashboard($user, ['center_id' => $this->center_id]);
        $data['centres'] = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id', 'name']);
        $data['job_roles'] = $this->center_id
            ? app(DomainLabEquipmentService::class)->jobRolesForCenter($user, $this->center_id)
            : [];
        $data['approved_equipment'] = ($this->center_id && $this->job_role !== '')
            ? app(DomainLabEquipmentService::class)->approvedList($user, $this->center_id, $this->job_role)
            : [];
        $data['lab_locations'] = collect($data['locations'] ?? [])->filter(fn ($location) => ($location['location_type'] ?? '') === 'domain_lab' || $this->asset_kind !== 'domain_lab')->values()->all();

        return $data;
    }
}
