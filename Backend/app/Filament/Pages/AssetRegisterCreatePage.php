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

class AssetRegisterCreatePage extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Add Asset';

    protected static ?string $slug = 'assets/register/create';

    protected string $view = 'filament.pages.assets-register-create';

    public string $asset_source = 'manual';

    public ?int $expense_claim_id = null;

    public ?int $expense_item_id = null;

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

    public ?string $purchased_on = null;

    public ?string $purchase_amount = null;

    public string $supplier = '';

    public string $invoice_reference = '';

    public ?string $warranty_expires_on = null;

    public string $condition = 'working';

    public int $working_quantity = 1;

    public int $non_working_quantity = 0;

    public int $under_repair_quantity = 0;

    public string $sop_form = '';

    public string $remarks = '';

    public $photo = null;

    public $invoice = null;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && app(AssetAccessService::class)->canManageRegister($user);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $user = auth()->user();
        $centres = app(AssetAccessService::class)->centerQuery($user)->orderBy('name')->get(['id']);
        if ($centres->count() === 1) {
            $this->center_id = (int) $centres->first()->id;
        }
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

    public function updatedExpenseClaimId(): void
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $this->expense_claim_id) {
            return;
        }
        $claim = collect(app(AssetService::class)->eligibleExpenseClaims($user, $this->center_id))->firstWhere('id', $this->expense_claim_id);
        if (! is_array($claim)) {
            return;
        }
        $this->center_id = (int) $claim['center_id'];
        $this->purchase_amount = (string) $claim['remaining_amount'];
        $this->purchased_on = $claim['purchased_on'];
        $this->supplier = (string) ($claim['supplier'] ?? '');
        $this->invoice_reference = (string) $claim['claim_number'];
        $this->name = $this->name !== '' ? $this->name : (string) (($claim['items'][0]['description'] ?? '') ?: 'Asset from '.$claim['claim_number']);
        $this->expense_item_id = $claim['items'][0]['id'] ?? null;
    }

    public function registerAsset(): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);
        try {
            app(AssetService::class)->register($user, [
                'asset_source' => $this->asset_source,
                'expense_claim_id' => $this->expense_claim_id,
                'expense_item_id' => $this->expense_item_id,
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
                'purchased_on' => $this->purchased_on,
                'purchase_amount' => $this->purchase_amount,
                'supplier' => $this->supplier ?: null,
                'invoice_reference' => $this->invoice_reference ?: null,
                'warranty_expires_on' => $this->warranty_expires_on,
                'condition' => $this->condition,
                'working_quantity' => $this->working_quantity,
                'non_working_quantity' => $this->non_working_quantity,
                'under_repair_quantity' => $this->under_repair_quantity,
                'sop_form' => $this->sop_form ?: null,
                'remarks' => $this->remarks ?: null,
                'photo' => $this->photo instanceof TemporaryUploadedFile ? $this->photo : null,
                'invoice' => $this->invoice instanceof TemporaryUploadedFile ? $this->invoice : null,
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
        $data['centres'] = app(AssetAccessService::class)->centerQuery($user)->with('scheme')->orderBy('name')->get(['id', 'name', 'scheme_id']);
        $data['expense_claims'] = $this->asset_source === 'expense'
            ? app(AssetService::class)->eligibleExpenseClaims($user, $this->center_id)
            : [];

        return $data;
    }
}
