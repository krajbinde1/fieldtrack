<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Assets\AssetService;
use App\Services\StudentBatch\StudentBatchAccessService;
use App\Services\StudentBatch\StudentBatchService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class StudentEntitlementsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Student & Batch Management';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Student Entitlements';

    protected static ?string $title = 'Student Entitlements';

    protected static ?string $slug = 'student-batches/entitlements';

    protected string $view = 'filament.pages.student-batches-entitlements';

    public ?int $inspection_batch_id = null;

    public string $entitlement_code = 'uniform';

    /** @var list<int|string> */
    public array $admission_ids = [];

    public int $quantity = 1;

    public ?string $distributed_on = null;

    public ?int $asset_id = null;

    public bool $acknowledged = false;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(StudentBatchAccessService::class)->canViewModule($user) && ! $user->isFinanceTeam();
    }
    public static function shouldRegisterNavigation(): bool
    {
        return \App\Filament\Support\AdminNavigation::registerMergedItem(static::canAccess());
    }

    public function mount(): void
    {
        $this->distributed_on = now()->toDateString();
    }

    public function distribute(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(StudentBatchService::class)->distributeEntitlement($user, [
                'inspection_batch_id' => $this->inspection_batch_id,
                'entitlement_code' => $this->entitlement_code,
                'admission_ids' => $this->admission_ids,
                'quantity' => $this->quantity,
                'distributed_on' => $this->distributed_on,
                'asset_id' => $this->asset_id,
                'acknowledged' => $this->acknowledged,
            ]);
            $this->admission_ids = [];
            $this->message = 'Entitlement distribution recorded.';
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

        $service = app(StudentBatchService::class);
        $records = $service->entitlementRecords($user);

        return [
            'metrics' => $service->dashboard($user)['metrics'] ?? [],
            'types' => $records['types'] ?? [],
            'records' => $records['distributions'] ?? [],
            'batches' => $service->batches($user),
            'students' => $service->students($user),
            'tablets' => collect(app(AssetService::class)->records($user))->where('tracking_mode', 'individual')->where('allocation_status', 'available')->values()->all(),
            'can_manage' => app(StudentBatchAccessService::class)->canManage($user),
            'note' => 'Required quantities come from verified project requirements. Tablet distribution uses Asset Allocation.',
        ];
    }
}
