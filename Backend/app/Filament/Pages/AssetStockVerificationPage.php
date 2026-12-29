<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Assets\AssetAccessService;
use App\Services\Assets\AssetService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AssetStockVerificationPage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Asset & Equipment Management';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Stock Verification';

    protected static ?string $title = 'Stock Verification';

    protected static ?string $slug = 'assets/verification';

    protected string $view = 'filament.pages.assets-verification';

    public ?int $asset_id = null;

    public int $physical_quantity = 0;

    public int $working_quantity = 0;

    public int $non_working_quantity = 0;

    public int $under_repair_quantity = 0;

    public string $remarks = '';

    public $photo = null;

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

    public function verifyStock(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->verifyStock($user, [
                'asset_id' => $this->asset_id,
                'physical_quantity' => $this->physical_quantity,
                'working_quantity' => $this->working_quantity,
                'non_working_quantity' => $this->non_working_quantity,
                'under_repair_quantity' => $this->under_repair_quantity,
                'remarks' => $this->remarks ?: null,
                'photo' => $this->photo instanceof TemporaryUploadedFile ? $this->photo : null,
            ]);
            $this->message = 'Stock verification recorded. Asset quantities were not overwritten.';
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
            'records' => $service->verifications($user),
            'assets' => $service->records($user),
            'can_manage' => app(AssetAccessService::class)->canVerify($user),
            'note' => 'Record physical availability, quantity, condition, photo evidence and remarks.',
        ];
    }
}
