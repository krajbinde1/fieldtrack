<?php

namespace App\Filament\Pages;

use App\Models\Admission;
use App\Models\AssetAllocation;
use App\Models\Employee;
use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class AssetAllocationPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Asset Allocation';

    protected static ?string $title = 'Asset Allocation';

    protected static ?string $slug = 'assets/allocation';

    protected string $view = 'filament.pages.assets-allocation';

    public ?int $asset_id = null;

    public string $assignee_type = 'student';

    public ?int $admission_id = null;

    public ?int $employee_id = null;

    public ?int $inspection_batch_id = null;

    public int $quantity = 1;

    public ?string $expected_return_on = null;

    public string $remarks = '';

    public ?int $return_allocation_id = null;

    public string $condition_at_return = 'working';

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

    public function allocateAsset(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->allocate($user, [
                'asset_id' => $this->asset_id,
                'assignee_type' => $this->assignee_type,
                'admission_id' => $this->admission_id,
                'employee_id' => $this->employee_id,
                'inspection_batch_id' => $this->inspection_batch_id,
                'quantity' => $this->quantity,
                'expected_return_on' => $this->expected_return_on,
                'remarks' => $this->remarks ?: null,
            ]);
            $this->message = 'Asset allocated.';
        } catch (\Throwable $exception) {
            $this->message = $exception->getMessage();
        }
    }

    public function returnAsset(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            $allocation = AssetAllocation::query()->findOrFail((int) $this->return_allocation_id);
            app(AssetService::class)->returnAllocation($user, $allocation, [
                'condition_at_return' => $this->condition_at_return,
            ]);
            $this->message = 'Asset returned.';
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
        $access = app(AssetAccessService::class);
        $centerIds = $access->centerQuery($user)->pluck('id');

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'records' => $service->allocations($user),
            'assets' => $service->records($user),
            'students' => Admission::query()->whereIn('center_id', $centerIds)->where('status', 'confirmed')->orderBy('full_name')->get(['id', 'full_name']),
            'employees' => Employee::query()->whereIn('center_id', $centerIds)->orderBy('full_name')->get(['id', 'full_name']),
            'can_manage' => $access->canManageRegister($user),
            'note' => 'An individually tracked asset cannot have two active allocations. Allocated assets may still be Working.',
        ];
    }
}
