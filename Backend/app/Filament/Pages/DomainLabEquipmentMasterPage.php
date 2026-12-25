<?php

namespace App\Filament\Pages;

use App\Models\DomainLabEquipment;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\DomainLabEquipmentService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class DomainLabEquipmentMasterPage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Equipment Master';

    protected static ?string $title = 'Equipment Master';

    protected static ?string $slug = 'assets/equipment-master';

    protected string $view = 'filament.pages.assets-equipment-master';

    public ?int $edit_id = null;

    public string $job_role = '';

    public string $qp_code = '';

    public string $equipment_name = '';

    public string $specification = '';

    public ?int $required_quantity = null;

    public string $unit = 'Nos';

    public ?int $training_capacity = null;

    public $import_file = null;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canConfigure($user);
    }

    public function saveMaster(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            $existing = $this->edit_id ? DomainLabEquipment::query()->findOrFail($this->edit_id) : null;
            app(DomainLabEquipmentService::class)->saveMaster($user, [
                'job_role' => $this->job_role,
                'qp_code' => $this->qp_code ?: null,
                'equipment_name' => $this->equipment_name,
                'specification' => $this->specification ?: null,
                'required_quantity' => $this->required_quantity,
                'unit' => $this->unit ?: 'Nos',
                'training_capacity' => $this->training_capacity,
                'is_active' => true,
            ], $existing);
            $this->reset(['edit_id', 'job_role', 'qp_code', 'equipment_name', 'specification', 'required_quantity', 'training_capacity']);
            $this->unit = 'Nos';
            $this->message = 'Equipment master saved.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function editMaster(int $id): void
    {
        $row = DomainLabEquipment::query()->findOrFail($id);
        $this->edit_id = $row->id;
        $this->job_role = $row->job_role;
        $this->qp_code = (string) $row->qp_code;
        $this->equipment_name = $row->equipment_name;
        $this->specification = (string) $row->specification;
        $this->required_quantity = $row->required_quantity;
        $this->unit = $row->unit;
        $this->training_capacity = $row->training_capacity;
    }

    public function deactivateMaster(int $id): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        app(DomainLabEquipmentService::class)->saveMaster($user, ['is_active' => false], DomainLabEquipment::query()->findOrFail($id));
        $this->message = 'Equipment master deactivated.';
    }

    public function importMasters(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            abort_unless($this->import_file instanceof TemporaryUploadedFile, 422, 'Select an Excel file.');
            $result = app(DomainLabEquipmentService::class)->importMasters($user, $this->import_file);
            $this->message = 'Imported '.$result['created'].' new and '.$result['updated'].' updated equipment rows.';
            $this->import_file = null;
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return ['rows' => app(DomainLabEquipmentService::class)->masters()];
    }
}
