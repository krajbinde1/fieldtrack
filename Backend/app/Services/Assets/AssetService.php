<?php

namespace App\Services\Assets;

use App\Enums\ExpenseClassification;
use App\Enums\ExpensePaymentStatus;
use App\Enums\ExpensePaymentType;
use App\Enums\ExpenseType;
use App\Models\Asset;
use App\Models\AssetAllocation;
use App\Models\AssetAuditLog;
use App\Models\AssetCategory;
use App\Models\AssetDisposal;
use App\Models\AssetExpenseLink;
use App\Models\AssetLocation;
use App\Models\AssetNumberingSetting;
use App\Models\AssetRepair;
use App\Models\AssetStockVerification;
use App\Models\AssetTransfer;
use App\Models\AssetType;
use App\Models\Center;
use App\Models\ExpenseClaim;
use App\Models\ExpenseItem;
use App\Models\Task;
use App\Models\User;
use App\Services\Expenses\ExpenseClaimService;
use App\Services\Notifications\WalletNotifier;
use App\Services\Tasks\TaskService;
use App\Support\Assets\AssetCatalog;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AssetService
{
    public function __construct(
        private readonly AssetAccessService $access,
        private readonly AssetMasterService $master,
        private readonly ExpenseClaimService $expenses,
        private readonly TaskService $tasks,
        private readonly WalletNotifier $notifier,
    ) {}

    public function dashboard(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $assets = $this->filtered($user, $filters)->where('lifecycle', 'active');

        $centres = $this->access->centerQuery($user)->orderBy('name')->get(['id', 'name', 'scheme_id']);

        return [
            'metrics' => [
                'total_units' => (clone $assets)->sum('quantity'),
                'working' => (clone $assets)->sum('working_quantity'),
                'non_working' => (clone $assets)->sum('non_working_quantity'),
                'under_repair' => (clone $assets)->sum('under_repair_quantity'),
                'allocated' => AssetAllocation::query()->whereIn('asset_id', (clone $assets)->pluck('id'))->where('status', 'allocated')->sum('quantity'),
                'transfer_pending' => AssetTransfer::query()->whereIn('asset_id', (clone $assets)->pluck('id'))->whereIn('status', ['requested', 'approved', 'dispatched', 'in_transit'])->count(),
                'warranty_expiring' => (clone $assets)->whereNotNull('warranty_expires_on')->whereBetween('warranty_expires_on', [now()->toDateString(), now()->addDays(30)->toDateString()])->count(),
            ],
            'assets' => (clone $assets)->with(['center.scheme', 'category', 'assetLocation'])->orderBy('name')->limit(300)->get()->map(fn (Asset $asset) => $this->assetCard($asset, $user))->all(),
            'categories' => AssetCategory::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'all_categories' => AssetCategory::query()->orderBy('sort_order')->get(),
            'locations' => $this->locations($user, isset($filters['center_id']) ? (int) $filters['center_id'] : null),
            'centres' => $centres,
            'selected_center_id' => $centres->count() === 1 ? (int) $centres->first()->id : ($filters['center_id'] ?? null),
            'hide_center_dropdown' => $centres->count() === 1,
            'location_types' => AssetCatalog::locationTypes(),
            'sop_forms' => AssetCatalog::sopForms(),
            'can_manage' => $this->access->canManageRegister($user),
            'can_register' => $this->access->canRegister($user),
            'can_update_physical' => $this->access->canUpdatePhysical($user),
            'can_verify' => $this->access->canVerify($user),
            'can_configure' => $this->access->canConfigure($user),
            'can_manage_locations' => $this->access->canManageLocations($user),
            'can_view_purchase' => false,
            'job_roles' => $centres->count() === 1
                ? app(DomainLabEquipmentService::class)->jobRolesForCenter($user, (int) $centres->first()->id)
                : [],
            'note' => 'Physical asset tracking for assigned centres.',
            'statuses' => [
                'condition' => AssetCatalog::conditions(),
                'allocation' => AssetCatalog::allocationStatuses(),
                'transfer' => AssetCatalog::transferStatuses(),
                'lifecycle' => AssetCatalog::lifecycles(),
            ],
        ];
    }

    public function register(User $user, array $input): Asset
    {
        abort_unless($this->access->canRegister($user), 403);
        $this->master->ensureSeeded();
        $center = $this->access->assertCanViewCenter($user, (int) $input['center_id']);
        $mode = $input['tracking_mode'] ?? 'individual';
        abort_unless(in_array($mode, ['individual', 'bulk'], true), 422);
        $quantity = ! empty($input['allow_zero_quantity'])
            ? max(0, (int) ($input['quantity'] ?? 0))
            : max(1, (int) ($input['quantity'] ?? 1));
        $source = 'manual';
        $claim = null;
        $item = null;

        $units = $this->individualUnits($mode, $quantity, $input);
        if ($mode === 'individual') {
            foreach ($units as $unit) {
                if (filled($unit['serial_number'] ?? null) && Asset::query()->where('serial_number', $unit['serial_number'])->exists()) {
                    throw ValidationException::withMessages(['serial_number' => 'Serial number must be unique for individually tracked assets.']);
                }
            }
        }

        $location = $this->resolveLocation($center->id, $input);
        $photoPath = $this->storeUpload($input['photo'] ?? null, 'asset-photos');
        $invoicePath = null;
        $conditionQty = $this->conditionQuantities($mode, $quantity, $input);

        $created = DB::transaction(function () use ($user, $center, $input, $mode, $quantity, $units, $location, $photoPath, $invoicePath, $conditionQty, $source, $claim, $item) {
            $category = AssetCategory::query()->find((int) $input['asset_category_id']);
            $assets = [];
            $rows = $mode === 'individual' ? $units : [[
                'serial_number' => null,
                'condition' => $input['condition'] ?? $this->dominantCondition($conditionQty),
            ]];
            foreach ($rows as $index => $unit) {
                $unitQty = $mode === 'individual' ? 1 : max($quantity, 0);
                $unitCondition = $unit['condition'] ?? ($input['condition'] ?? 'working');
                $unitCounts = $mode === 'individual'
                    ? $this->conditionQuantities('individual', 1, ['condition' => $unitCondition])
                    : $conditionQty;
                $code = $this->nextAssetId($input['category_code'] ?? $category?->code);
                $asset = Asset::query()->create([
                    'center_id' => $center->id,
                    'asset_category_id' => (int) $input['asset_category_id'],
                    'asset_type_id' => $input['asset_type_id'] ?? null,
                    'asset_location_id' => $location?->id,
                    'tracking_mode' => $mode,
                    'name' => $input['name'],
                    'brand' => $input['brand'] ?? null,
                    'model' => $input['model'] ?? null,
                    'serial_number' => $mode === 'individual' ? ($unit['serial_number'] ?? null) : null,
                    'unique_asset_id' => $code,
                    'qr_token' => Str::uuid()->toString(),
                    'registered_on' => $input['registered_on'] ?? now()->toDateString(),
                    'quantity' => $unitQty,
                    'available_quantity' => $unitQty,
                    'working_quantity' => $unitCounts['working'],
                    'non_working_quantity' => $unitCounts['non_working'],
                    'under_repair_quantity' => $unitCounts['under_repair'],
                    'location' => $location?->name ?? ($input['location'] ?? null),
                    'purchased_on' => null,
                    'purchase_amount' => null,
                    'supplier' => null,
                    'invoice_reference' => null,
                    'warranty_expires_on' => $input['warranty_expires_on'] ?? null,
                    'condition' => $unitCondition,
                    'allocation_status' => 'available',
                    'transfer_status' => 'none',
                    'lifecycle' => 'active',
                    'invoice_path' => $invoicePath,
                    'photo_path' => $photoPath,
                    'remarks' => $input['remarks'] ?? null,
                    'sop_form' => $input['sop_form'] ?? null,
                    'required_quantity' => $input['required_quantity'] ?? null,
                    'asset_source' => $source,
                    'domain_lab_equipment_id' => $input['domain_lab_equipment_id'] ?? null,
                    'job_role' => $input['job_role'] ?? null,
                    'qp_code' => $input['qp_code'] ?? null,
                    'unit' => $input['unit'] ?? null,
                ]);
                $this->audit($user, $asset, 'registered', ['quantity' => $unitQty, 'unit' => $index + 1]);
                $assets[] = $asset;
            }

            return $assets[0];
        });

        return $created->fresh(['category', 'type', 'center', 'assetLocation', 'expenseLinks.claim']);
    }

    public function allocate(User $user, array $input): AssetAllocation
    {
        abort_unless($this->access->canManageRegister($user), 403);
        $asset = Asset::query()->findOrFail((int) $input['asset_id']);
        $this->access->assertCanViewAsset($user, $asset);
        abort_if($asset->lifecycle !== 'active', 422);
        $quantity = max(1, (int) ($input['quantity'] ?? 1));
        $key = $input['idempotency_key'] ?? null;
        if ($key) {
            $existing = AssetAllocation::query()->where('idempotency_key', $key)->first();
            if ($existing instanceof AssetAllocation) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($user, $asset, $input, $quantity, $key) {
            $asset = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
            if ($asset->tracking_mode === 'individual' && $asset->allocations()->where('status', 'allocated')->exists()) {
                throw ValidationException::withMessages(['asset_id' => 'An individually tracked asset cannot have two active allocations.']);
            }
            if ($quantity > $asset->available_quantity) {
                throw ValidationException::withMessages(['quantity' => 'Allocated quantity cannot exceed available stock.']);
            }
            $allocation = AssetAllocation::query()->create([
                'asset_id' => $asset->id,
                'center_id' => $asset->center_id,
                'assignee_type' => $input['assignee_type'],
                'admission_id' => $input['assignee_type'] === 'student' ? ($input['admission_id'] ?? null) : null,
                'employee_id' => $input['assignee_type'] === 'employee' ? ($input['employee_id'] ?? null) : null,
                'inspection_batch_id' => $input['inspection_batch_id'] ?? null,
                'allocated_on' => $input['allocated_on'] ?? now()->toDateString(),
                'condition_at_issue' => $input['condition_at_issue'] ?? $asset->condition,
                'quantity' => $quantity,
                'expected_return_on' => $input['expected_return_on'] ?? null,
                'status' => 'allocated',
                'remarks' => $input['remarks'] ?? null,
                'allocated_by_user_id' => $user->id,
                'idempotency_key' => $key,
            ]);
            $asset->forceFill([
                'available_quantity' => $asset->available_quantity - $quantity,
                'allocation_status' => $asset->tracking_mode === 'individual' ? 'allocated' : ($asset->available_quantity - $quantity === 0 ? 'allocated' : 'available'),
            ])->save();
            $this->audit($user, $asset, 'allocated', ['allocation_id' => $allocation->id, 'quantity' => $quantity]);

            return $allocation;
        });
    }

    public function returnAllocation(User $user, AssetAllocation $allocation, array $input): AssetAllocation
    {
        abort_unless($this->access->canManageRegister($user), 403);
        $asset = $allocation->asset;
        $this->access->assertCanViewAsset($user, $asset);

        return DB::transaction(function () use ($user, $allocation, $asset, $input) {
            abort_if($allocation->status !== 'allocated', 422);
            $allocation->forceFill([
                'status' => 'returned',
                'returned_on' => $input['returned_on'] ?? now()->toDateString(),
                'condition_at_return' => $input['condition_at_return'] ?? $asset->condition,
                'remarks' => $input['remarks'] ?? $allocation->remarks,
            ])->save();
            $asset = Asset::query()->whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $stillAllocated = $asset->allocations()->where('status', 'allocated')->sum('quantity');
            $asset->forceFill([
                'available_quantity' => $asset->available_quantity + $allocation->quantity,
                'allocation_status' => $stillAllocated > 0 ? 'allocated' : 'available',
                'condition' => $input['condition_at_return'] ?? $asset->condition,
            ])->save();
            $this->audit($user, $asset, 'returned', ['allocation_id' => $allocation->id]);

            return $allocation->fresh();
        });
    }

    public function requestTransfer(User $user, array $input): AssetTransfer
    {
        abort_unless($user->isCenterManager() || $user->isAdmin(), 403);
        $asset = Asset::query()->findOrFail((int) $input['asset_id']);
        $this->access->assertCanViewCenter($user, (int) $asset->center_id);
        $destination = Center::query()->whereKey((int) $input['destination_center_id'])->where('is_active', true)->firstOrFail();
        abort_if((int) $destination->id === (int) $asset->center_id, 422);
        if ($asset->tracking_mode === 'individual' && $asset->allocations()->where('status', 'allocated')->exists() && empty($input['authorized_override'])) {
            throw ValidationException::withMessages(['asset_id' => 'Resolve the active allocation before transferring this asset.']);
        }
        $key = $input['idempotency_key'] ?? null;
        if ($key && ($existing = AssetTransfer::query()->where('idempotency_key', $key)->first())) {
            return $existing;
        }

        $transfer = AssetTransfer::query()->create([
            'asset_id' => $asset->id,
            'source_center_id' => $asset->center_id,
            'destination_center_id' => $destination->id,
            'quantity' => min((int) ($input['quantity'] ?? 1), $asset->available_quantity),
            'reason' => (string) $input['reason'],
            'requested_by_user_id' => $user->id,
            'requested_at' => now(),
            'status' => 'requested',
            'idempotency_key' => $key,
        ]);
        $asset->forceFill(['transfer_status' => 'requested'])->save();
        $this->audit($user, $asset, 'transfer_requested', ['transfer_id' => $transfer->id]);

        return $transfer;
    }

    public function reviewTransfer(User $user, AssetTransfer $transfer, string $result): AssetTransfer
    {
        abort_unless($this->access->canApprove($user), 403);
        $visible = $this->access->centerQuery($user)->pluck('id')->all();
        abort_unless(in_array((int) $transfer->source_center_id, $visible, true) || in_array((int) $transfer->destination_center_id, $visible, true) || $user->isAdmin(), 403);
        abort_unless($transfer->status === 'requested', 422);
        $status = $result === 'approved' ? 'approved' : 'rejected';
        $transfer->forceFill([
            'status' => $status,
            'approved_by_user_id' => $user->id,
            'approved_at' => now(),
        ])->save();
        $transfer->asset->forceFill(['transfer_status' => $status === 'approved' ? 'approved' : 'none'])->save();
        $this->audit($user, $transfer->asset, 'transfer_'.$status, ['transfer_id' => $transfer->id]);

        return $transfer->fresh();
    }

    public function dispatchTransfer(User $user, AssetTransfer $transfer): AssetTransfer
    {
        abort_unless($user->isCenterManager() || $user->isAdmin(), 403);
        $this->access->assertCanViewCenter($user, (int) $transfer->source_center_id);

        return DB::transaction(function () use ($user, $transfer) {
            $transfer = AssetTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            abort_unless($transfer->status === 'approved', 422);
            $asset = Asset::query()->whereKey($transfer->asset_id)->lockForUpdate()->firstOrFail();
            if ($transfer->quantity > $asset->available_quantity) {
                throw ValidationException::withMessages(['quantity' => 'Available stock is not enough to dispatch.']);
            }
            $updates = [
                'available_quantity' => $asset->available_quantity - $transfer->quantity,
                'transfer_status' => 'in_transit',
            ];
            if ($asset->tracking_mode === 'bulk') {
                $updates['quantity'] = $asset->quantity - $transfer->quantity;
            }
            $asset->forceFill($updates)->save();
            $transfer->forceFill(['status' => 'in_transit', 'dispatched_at' => now(), 'condition_at_dispatch' => $asset->condition])->save();
            $this->audit($user, $asset, 'transfer_dispatched', ['transfer_id' => $transfer->id]);

            return $transfer->fresh();
        });
    }

    public function receiveTransfer(User $user, AssetTransfer $transfer): AssetTransfer
    {
        abort_unless($user->isCenterManager() || $user->isAdmin(), 403);
        $this->access->assertCanViewCenter($user, (int) $transfer->destination_center_id);

        return DB::transaction(function () use ($user, $transfer) {
            $transfer = AssetTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            abort_unless($transfer->status === 'in_transit', 422);
            $asset = Asset::query()->whereKey($transfer->asset_id)->lockForUpdate()->firstOrFail();
            if ($asset->tracking_mode === 'individual' || (int) $asset->quantity === 0) {
                $asset->forceFill([
                    'center_id' => $transfer->destination_center_id,
                    'quantity' => max(1, (int) $asset->quantity + ($asset->tracking_mode === 'individual' ? 0 : $transfer->quantity)),
                    'available_quantity' => $asset->available_quantity + $transfer->quantity,
                    'transfer_status' => 'received',
                ])->save();
            } else {
                $destination = Asset::query()
                    ->where('center_id', $transfer->destination_center_id)
                    ->where('tracking_mode', 'bulk')
                    ->where('asset_category_id', $asset->asset_category_id)
                    ->where('name', $asset->name)
                    ->where('lifecycle', 'active')
                    ->lockForUpdate()
                    ->first();
                if (! $destination instanceof Asset) {
                    $asset->loadMissing('category');
                $destination = $asset->replicate(['unique_asset_id', 'qr_token', 'serial_number']);
                    $destination->center_id = $transfer->destination_center_id;
                    $destination->unique_asset_id = $this->nextAssetId($asset->category?->code);
                    $destination->qr_token = Str::uuid()->toString();
                    $destination->quantity = 0;
                    $destination->available_quantity = 0;
                    $destination->transfer_status = 'none';
                    $destination->save();
                }
                $destination->forceFill([
                    'quantity' => $destination->quantity + $transfer->quantity,
                    'available_quantity' => $destination->available_quantity + $transfer->quantity,
                    'transfer_status' => 'received',
                ])->save();
                $asset->forceFill(['transfer_status' => 'none'])->save();
                $this->audit($user, $destination, 'transfer_received', ['transfer_id' => $transfer->id, 'from_asset_id' => $asset->id]);
            }
            $transfer->forceFill([
                'status' => 'received',
                'received_by_user_id' => $user->id,
                'received_at' => now(),
                'condition_at_receipt' => $asset->condition,
            ])->save();
            $this->audit($user, $asset, 'transfer_received', ['transfer_id' => $transfer->id]);

            return $transfer->fresh();
        });
    }

    public function cancelTransfer(User $user, AssetTransfer $transfer, string $reason): AssetTransfer
    {
        abort_unless($this->access->canApprove($user) || $user->isCenterManager(), 403);
        abort_if(in_array($transfer->status, ['received', 'cancelled', 'rejected'], true), 422);

        return DB::transaction(function () use ($user, $transfer, $reason) {
            $transfer = AssetTransfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            $asset = Asset::query()->whereKey($transfer->asset_id)->lockForUpdate()->firstOrFail();
            if ($transfer->status === 'in_transit') {
                $restore = [
                    'available_quantity' => $asset->available_quantity + $transfer->quantity,
                    'transfer_status' => 'none',
                ];
                if ($asset->tracking_mode === 'bulk') {
                    $restore['quantity'] = $asset->quantity + $transfer->quantity;
                }
                $asset->forceFill($restore)->save();
            } else {
                $asset->forceFill(['transfer_status' => 'none'])->save();
            }
            $transfer->forceFill(['status' => 'cancelled', 'remarks' => $reason])->save();
            $this->audit($user, $asset, 'transfer_cancelled', ['transfer_id' => $transfer->id]);

            return $transfer->fresh();
        });
    }

    public function reportRepair(User $user, array $input): AssetRepair
    {
        abort_unless($this->access->canManageRegister($user) || $user->isEmployeeUser(), 403);
        $asset = Asset::query()->findOrFail((int) $input['asset_id']);
        $this->access->assertCanViewAsset($user, $asset);
        $repair = AssetRepair::query()->create([
            'asset_id' => $asset->id,
            'center_id' => $asset->center_id,
            'breakdown_on' => $input['breakdown_on'] ?? now()->toDateString(),
            'problem' => $input['problem'],
            'reported_by_user_id' => $user->id,
            'vendor' => $input['vendor'] ?? null,
            'estimated_cost' => $input['estimated_cost'] ?? null,
            'status' => 'reported',
            'remarks' => $input['remarks'] ?? null,
        ]);
        $this->syncCondition($asset, 'under_repair');
        if (! empty($input['create_expense']) && ($user->isCenterManager() || $user->isEmployeeUser())) {
            $claim = $this->expenses->save($user, [[
                'expense_date' => now()->toDateString(),
                'type' => ExpenseType::Other->value,
                'description' => 'Asset repair '.$asset->unique_asset_id.': '.$repair->problem,
                'amount' => $input['estimated_cost'] ?? 0,
                'expense_classification' => ExpenseClassification::Operating->value,
            ]], [], false, null, (int) $asset->center_id, ExpensePaymentType::Wallet->value, ExpenseClassification::Operating->value);
            $repair->forceFill(['expense_claim_id' => $claim->id])->save();
        }
        $this->audit($user, $asset, 'repair_reported', ['repair_id' => $repair->id]);

        return $repair->fresh();
    }

    public function advanceRepair(User $user, AssetRepair $repair, string $status, ?string $finalCondition = null): AssetRepair
    {
        abort_unless($this->access->canManageRegister($user) || $this->access->canApprove($user), 403);
        $allowed = ['under_review', 'approved_for_repair', 'under_repair', 'repair_completed', 'verified_working', 'unresolved', 'non_repairable'];
        abort_unless(in_array($status, $allowed, true), 422);
        $repair->forceFill([
            'status' => $status,
            'final_condition' => $finalCondition,
            'actual_completion_on' => in_array($status, ['repair_completed', 'verified_working', 'non_repairable'], true) ? now()->toDateString() : $repair->actual_completion_on,
        ])->save();
        if ($status === 'verified_working') {
            $this->syncCondition($repair->asset, 'working');
        } elseif ($status === 'non_repairable') {
            $this->syncCondition($repair->asset, 'non_working');
        }
        $this->audit($user, $repair->asset, 'repair_'.$status, ['repair_id' => $repair->id]);

        return $repair->fresh();
    }

    public function verifyStock(User $user, array $input): AssetStockVerification
    {
        abort_unless($this->access->canVerify($user), 403);
        $asset = Asset::query()->findOrFail((int) $input['asset_id']);
        $this->access->assertCanViewAsset($user, $asset);
        $physical = (int) $input['physical_quantity'];
        $allocated = (int) $asset->allocations()->where('status', 'allocated')->sum('quantity');
        $verification = AssetStockVerification::query()->create([
            'asset_id' => $asset->id,
            'center_id' => $asset->center_id,
            'registered_quantity' => $asset->quantity,
            'physical_quantity' => $physical,
            'working_quantity' => (int) ($input['working_quantity'] ?? 0),
            'non_working_quantity' => (int) ($input['non_working_quantity'] ?? 0),
            'under_repair_quantity' => (int) ($input['under_repair_quantity'] ?? 0),
            'allocated_quantity' => $allocated,
            'missing_quantity' => $asset->quantity - $physical,
            'variance' => $physical - $asset->quantity,
            'verified_on' => $input['verified_on'] ?? now()->toDateString(),
            'verified_at' => $input['verified_at'] ?? now(),
            'verified_by_user_id' => $user->id,
            'remarks' => $input['remarks'] ?? null,
            'evidence_path' => $this->storeUpload($input['photo'] ?? $input['evidence'] ?? null, 'asset-verifications'),
            'discrepancy_status' => $physical === $asset->quantity ? 'matched' : 'adjustment_requested',
        ]);
        $asset->forceFill(['last_verified_at' => $verification->verified_at ?? now()])->save();
        if ($physical !== $asset->quantity && $this->tasks->canAssign($user)) {
            $assignee = User::query()
                ->where('role', 'employee')
                ->whereHas('employee', fn ($query) => $query->where('center_id', $asset->center_id))
                ->value('id')
                ?: $asset->center?->primary_center_manager_id
                ?: $asset->center?->centerManagers()->where('users.is_active', true)->where('users.is_center_login', false)->value('users.id');
            $title = 'Asset stock discrepancy '.$asset->unique_asset_id;
            $alreadyOpen = Task::query()->where('center_id', $asset->center_id)->where('title', $title)->whereNotIn('status', ['completed', 'cancelled'])->exists();
            if ($assignee && ! $alreadyOpen) {
                try {
                    $this->tasks->assign($user, [
                        'center_id' => $asset->center_id,
                        'assignee_user_id' => $assignee,
                        'title' => $title,
                        'description' => 'Registered '.$asset->quantity.', physically available '.$physical.'.',
                        'due_date' => now()->addDays(7)->toDateString(),
                        'priority' => 'high',
                    ]);
                } catch (ValidationException) {
                    // The discrepancy remains recorded even if a task cannot be assigned.
                }
            }
        }
        $this->audit($user, $asset, 'stock_verified', ['verification_id' => $verification->id]);

        return $verification;
    }

    public function requestDisposal(User $user, Asset $asset, string $reason): AssetDisposal
    {
        abort_unless($this->access->canManageRegister($user), 403);
        $this->access->assertCanViewAsset($user, $asset);

        return AssetDisposal::query()->create([
            'asset_id' => $asset->id,
            'reason' => $reason,
            'requested_by_user_id' => $user->id,
            'status' => 'requested',
        ]);
    }

    public function approveDisposal(User $user, AssetDisposal $disposal): AssetDisposal
    {
        abort_unless($this->access->canApprove($user), 403);
        $disposal->forceFill(['status' => 'approved', 'approved_by_user_id' => $user->id, 'approved_at' => now()])->save();
        $disposal->asset->forceFill(['lifecycle' => 'disposed', 'available_quantity' => 0, 'allocation_status' => 'available'])->save();
        $this->audit($user, $disposal->asset, 'disposed', ['disposal_id' => $disposal->id]);

        return $disposal->fresh();
    }

    public function qr(User $user, Asset $asset): array
    {
        $this->access->assertCanViewAsset($user, $asset);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="80"><text x="8" y="40">'.$asset->unique_asset_id.'</text></svg>';
        if (class_exists(Writer::class)) {
            $writer = new Writer(new ImageRenderer(new RendererStyle(220), new SvgImageBackEnd()));
            $svg = $writer->writeString($asset->qr_token);
        }

        return [
            'asset' => $this->assetCard($asset, $user),
            'history' => [
                'repairs' => $asset->repairs()->latest('id')->limit(10)->get(),
                'transfers' => $asset->transfers()->latest('id')->limit(10)->get(),
                'allocations' => $asset->allocations()->with(['admission', 'employee'])->latest('id')->limit(10)->get(),
            ],
            'svg' => $svg,
        ];
    }

    public function findByToken(User $user, string $token): array
    {
        $asset = Asset::query()->where('qr_token', $token)->orWhere('unique_asset_id', $token)->firstOrFail();

        return $this->qr($user, $asset);
    }

    public function inspectionAssist(int $centerId, ?string $categoryCode = null, ?int $batchId = null): array
    {
        $query = Asset::query()->where('center_id', $centerId)->where('lifecycle', 'active')->with('category');
        if ($categoryCode) {
            $query->whereHas('category', fn ($q) => $q->where('code', $categoryCode));
        }
        $assets = $query->get();
        $tabletAllocations = [];
        if ($batchId) {
            $tabletAllocations = AssetAllocation::query()
                ->where('inspection_batch_id', $batchId)
                ->where('assignee_type', 'student')
                ->where('status', 'allocated')
                ->with(['asset', 'admission'])
                ->get()
                ->map(fn (AssetAllocation $allocation) => [
                    'admission_id' => $allocation->admission_id,
                    'student' => $allocation->admission?->full_name,
                    'unique_asset_id' => $allocation->asset?->unique_asset_id,
                    'condition' => $allocation->asset?->condition,
                ])->all();
        }

        return [
            'registered_quantity' => $assets->sum('quantity'),
            'working_quantity' => $assets->where('condition', 'working')->sum('quantity'),
            'non_working_quantity' => $assets->where('condition', 'non_working')->sum('quantity'),
            'under_repair_quantity' => $assets->where('condition', 'under_repair')->sum('quantity'),
            'required_quantity' => null,
            'physically_verified_working_quantity' => null,
            'tablet_allocations' => $tabletAllocations,
            'domain_lab_equipment' => app(DomainLabEquipmentService::class)->inspectionReference($centerId),
            'note' => 'Asset register quantities assist inspection. The inspector must independently verify equipment and record the physically verified working quantity. Required quantity is not assumed and inspection answers are not marked automatically.',
        ];
    }

    public function reportRows(User $user, string $report): array
    {
        $assets = $this->records($user);

        $domainLab = app(DomainLabEquipmentService::class)->centreEquipment($user);

        return match ($report) {
            'domain_lab' => array_merge(
                [['Centre', 'Job Role', 'Equipment Name', 'Required Quantity', 'Actual Available Quantity', 'Working Quantity', 'Non-Working Quantity', 'Under Repair Quantity', 'Physical Shortage', 'Working Equipment Shortage', 'Status', 'Last Verified Date']],
                collect($domainLab)->map(fn (array $row) => [$row['centre'], $row['job_role'], $row['equipment_name'], $row['required_quantity'], $row['actual_quantity'], $row['working_quantity'], $row['non_working_quantity'], $row['under_repair_quantity'], $row['physical_shortage'], $row['working_shortage'], $row['status'], $row['last_verified_at'] ?: '—'])->all(),
            ),
            'shortage' => array_merge(
                [['Centre', 'Job Role', 'Equipment Name', 'Required Quantity', 'Actual Available Quantity', 'Working Quantity', 'Physical Shortage', 'Working Equipment Shortage', 'Status']],
                collect($domainLab)->filter(fn (array $row) => $row['physical_shortage'] > 0 || $row['working_shortage'] > 0)->map(fn (array $row) => [$row['centre'], $row['job_role'], $row['equipment_name'], $row['required_quantity'], $row['actual_quantity'], $row['working_quantity'], $row['physical_shortage'], $row['working_shortage'], $row['status']])->values()->all(),
            ),
            'non_working' => array_merge(
                [['Centre', 'Job Role', 'Equipment Name', 'Non-Working Quantity', 'Under Repair Quantity', 'Status']],
                collect($domainLab)->filter(fn (array $row) => $row['non_working_quantity'] > 0)->map(fn (array $row) => [$row['centre'], $row['job_role'], $row['equipment_name'], $row['non_working_quantity'], $row['under_repair_quantity'], $row['status']])->values()->all(),
            ),
            'allocation' => array_merge(
                [['Asset', 'Unique Asset ID', 'Assignee', 'Status', 'Quantity']],
                collect($this->allocations($user))->map(fn ($row) => [$row->asset?->name, $row->asset?->unique_asset_id, $row->admission?->full_name ?? $row->employee?->full_name, $row->status, $row->quantity])->all(),
            ),
            'tablet' => array_merge(
                [['Student', 'Asset', 'Unique Asset ID', 'Status']],
                collect($this->allocations($user))->where('assignee_type', 'student')->map(fn ($row) => [$row->admission?->full_name, $row->asset?->name, $row->asset?->unique_asset_id, $row->status])->values()->all(),
            ),
            'employee' => array_merge(
                [['Employee', 'Asset', 'Unique Asset ID', 'Status']],
                collect($this->allocations($user))->where('assignee_type', 'employee')->map(fn ($row) => [$row->employee?->full_name, $row->asset?->name, $row->asset?->unique_asset_id, $row->status])->values()->all(),
            ),
            'transfer' => array_merge(
                [['Asset', 'Source', 'Destination', 'Status', 'Quantity']],
                collect($this->transfers($user))->map(fn ($row) => [$row->asset?->name, $row->sourceCenter?->name, $row->destinationCenter?->name, $row->status, $row->quantity])->all(),
            ),
            'repair' => array_merge(
                [['Asset', 'Problem', 'Status']],
                collect($this->repairs($user))->map(fn ($row) => [$row->asset?->name, $row->problem, $row->status])->all(),
            ),
            'verification' => array_merge(
                [['Asset', 'Registered', 'Physical', 'Working', 'Non-Working', 'Under Repair', 'Verified On', 'Verified By', 'Remarks', 'Status']],
                collect($this->verifications($user))->map(fn ($row) => [$row->asset?->name, $row->registered_quantity, $row->physical_quantity, $row->working_quantity, $row->non_working_quantity, $row->under_repair_quantity, optional($row->verified_at)?->toDateTimeString() ?: optional($row->verified_on)?->toDateString(), $row->verifier?->name, $row->remarks, $row->discrepancy_status])->all(),
            ),
            'warranty' => array_merge(
                [['Asset', 'Unique Asset ID', 'Warranty Expiry']],
                Asset::query()->whereIn('id', collect($assets)->pluck('id'))->whereNotNull('warranty_expires_on')->orderBy('warranty_expires_on')->get()
                    ->map(fn (Asset $asset) => [$asset->name, $asset->unique_asset_id, optional($asset->warranty_expires_on)?->toDateString()])->all(),
            ),
            'disposal' => array_merge(
                [['Asset', 'Reason', 'Status']],
                AssetDisposal::query()->whereIn('asset_id', collect($assets)->pluck('id'))->with('asset')->latest('id')->get()
                    ->map(fn ($row) => [$row->asset?->name, $row->reason, $row->status])->all(),
            ),
            'working' => array_merge(
                [['Asset', 'Unique Asset ID', 'Condition', 'Allocation']],
                collect($assets)->whereIn('condition', ['working', 'non_working'])->map(fn (array $asset) => [$asset['name'], $asset['unique_asset_id'], $asset['condition'], $asset['allocation_status']])->values()->all(),
            ),
            'repair_assets' => array_merge(
                [['Asset', 'Unique Asset ID', 'Condition']],
                collect($assets)->where('condition', 'under_repair')->map(fn (array $asset) => [$asset['name'], $asset['unique_asset_id'], $asset['condition']])->values()->all(),
            ),
            default => array_merge(
                [['Asset', 'Unique Asset ID', 'Centre', 'Condition', 'Allocation', 'Quantity']],
                collect($assets)->map(fn (array $asset) => [$asset['name'], $asset['unique_asset_id'], $asset['centre'], $asset['condition'], $asset['allocation_status'], $asset['quantity']])->all(),
            ),
        };
    }

    public function records(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();

        return $this->filtered($user, $filters)->with(['center.scheme', 'category', 'assetLocation'])->orderBy('name')->limit(300)->get()->map(fn (Asset $asset) => $this->assetCard($asset, $user))->all();
    }

    public function allocations(User $user): array
    {
        $assetIds = $this->filtered($user, [])->pluck('id');

        return AssetAllocation::query()->whereIn('asset_id', $assetIds)->with(['asset', 'admission', 'employee'])->latest('id')->limit(300)->get()->all();
    }

    public function transfers(User $user): array
    {
        $centerIds = $this->access->centerQuery($user)->pluck('id')->all() ?: [0];

        return AssetTransfer::query()->where(function ($q) use ($centerIds) {
            $q->whereIn('source_center_id', $centerIds)->orWhereIn('destination_center_id', $centerIds);
        })->with(['asset', 'sourceCenter', 'destinationCenter'])->latest('id')->limit(300)->get()->all();
    }

    public function repairs(User $user): array
    {
        $assetIds = $this->filtered($user, [])->pluck('id');

        return AssetRepair::query()->whereIn('asset_id', $assetIds)->with('asset')->latest('id')->limit(300)->get()->all();
    }

    public function verifications(User $user): array
    {
        $assetIds = $this->filtered($user, [])->pluck('id');

        return AssetStockVerification::query()->whereIn('asset_id', $assetIds)->with(['asset', 'verifier'])->latest('id')->limit(300)->get()->all();
    }

    public function outstandingForAdmission(int $admissionId): array
    {
        return AssetAllocation::query()->where('admission_id', $admissionId)->where('status', 'allocated')->with('asset')->get()->all();
    }

    public function warrantyAlerts(User $user): array
    {
        $this->master->ensureSeeded();
        $assets = $this->filtered($user, [])->where('lifecycle', 'active')
            ->whereNotNull('warranty_expires_on')
            ->whereDate('warranty_expires_on', '<=', now()->addDays(30)->toDateString())
            ->get();
        foreach ($assets as $asset) {
            $this->notifier->notify(
                $user,
                'asset_warranty_expiring',
                'asset-warranty:'.$asset->id.':'.$user->id,
                'Warranty expiring',
                $asset->name.' ('.$asset->unique_asset_id.') warranty expires '.$asset->warranty_expires_on?->toDateString(),
                '/assets/'.$asset->id,
            );
        }

        return $assets->map(fn (Asset $asset) => $this->assetCard($asset, $user))->all();
    }

    public function createCategory(User $user, string $name): AssetCategory
    {
        abort_unless($this->access->canConfigure($user), 403);
        $name = trim($name);
        abort_if($name === '', 422, 'Category name is required.');
        $existing = AssetCategory::query()->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        if ($existing instanceof AssetCategory) {
            throw ValidationException::withMessages(['name' => 'This asset category already exists.']);
        }

        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'OTH', 0, 6));
        if (AssetCategory::query()->where('code', $code)->exists()) {
            $code .= AssetCategory::query()->count() + 1;
        }

        return AssetCategory::query()->create([
            'code' => $code,
            'name' => $name,
            'is_active' => true,
            'sort_order' => AssetCategory::query()->count() + 1,
        ]);
    }

    public function updateCategory(User $user, AssetCategory $category, array $input): AssetCategory
    {
        abort_unless($this->access->canConfigure($user), 403);
        if (array_key_exists('name', $input) && filled($input['name'])) {
            $duplicate = AssetCategory::query()
                ->whereRaw('LOWER(name) = ?', [strtolower(trim((string) $input['name']))])
                ->where('id', '!=', $category->id)
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['name' => 'This asset category already exists.']);
            }
            $category->name = trim((string) $input['name']);
        }
        if (array_key_exists('is_active', $input)) {
            $category->is_active = (bool) $input['is_active'];
        }
        $category->save();

        return $category->fresh();
    }

    /** @return list<array<string, mixed>> */
    public function locations(User $user, ?int $centerId = null): array
    {
        $centerIds = $this->access->centerQuery($user)->pluck('id')->all() ?: [0];
        if ($centerId) {
            $this->access->assertCanViewCenter($user, $centerId);
            $centerIds = [$centerId];
        }

        return AssetLocation::query()
            ->whereIn('center_id', $centerIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (AssetLocation $location) => [
                'id' => $location->id,
                'center_id' => $location->center_id,
                'location_type' => $location->location_type,
                'location_type_label' => AssetCatalog::locationTypes()[$location->location_type] ?? $location->location_type,
                'name' => $location->name,
            ])
            ->all();
    }

    public function saveLocation(User $user, array $input): AssetLocation
    {
        abort_unless($this->access->canManageLocations($user), 403);
        $center = $this->access->assertCanViewCenter($user, (int) $input['center_id']);
        $type = (string) ($input['location_type'] ?? '');
        abort_unless(array_key_exists($type, AssetCatalog::locationTypes()), 422, 'Select a valid location type.');
        $name = trim((string) ($input['name'] ?? ''));
        abort_if($name === '', 422, 'Location name is required.');
        $existing = AssetLocation::query()->where('center_id', $center->id)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
        if ($existing instanceof AssetLocation) {
            $existing->forceFill(['location_type' => $type, 'is_active' => true])->save();

            return $existing;
        }

        return AssetLocation::query()->create([
            'center_id' => $center->id,
            'location_type' => $type,
            'name' => $name,
            'is_active' => true,
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function eligibleExpenseClaims(User $user, ?int $centerId = null): array
    {
        abort_unless($this->access->canManageRegister($user) || $this->access->canViewPurchase($user), 403);
        $centerIds = $this->access->centerQuery($user)->pluck('id')->all() ?: [0];
        if ($centerId) {
            $this->access->assertCanViewCenter($user, $centerId);
            $centerIds = [$centerId];
        }

        return ExpenseClaim::query()
            ->with(['items', 'vendor', 'center'])
            ->whereIn('center_id', $centerIds)
            ->whereIn('payment_status', [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet])
            ->where(function ($query): void {
                $query->where('expense_classification', ExpenseClassification::Asset)
                    ->orWhereHas('items', fn ($items) => $items->where('expense_classification', ExpenseClassification::Asset));
            })
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (ExpenseClaim $claim) => $this->expenseClaimCard($claim))
            ->all();
    }

    public function createType(User $user, int $categoryId, string $name, string $mode): AssetType
    {
        abort_unless($this->access->canConfigure($user), 403);

        return AssetType::query()->firstOrCreate(
            ['asset_category_id' => $categoryId, 'name' => $name],
            ['tracking_mode' => $mode, 'is_active' => true],
        );
    }

    private function filtered(User $user, array $filters)
    {
        $query = Asset::query()->whereIn('center_id', $this->access->centerQuery($user)->pluck('id')->all() ?: [0]);
        if ($user->isEmployeeUser() && ! $user->isCenterManager() && ! $user->isAdmin()) {
            $query->whereHas('allocations', fn ($q) => $q->where('employee_id', $user->employee_id));
        }
        foreach (['center_id', 'asset_category_id', 'asset_location_id', 'condition', 'allocation_status', 'transfer_status'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['scheme_id'])) {
            $query->whereHas('center', fn ($center) => $center->where('scheme_id', (int) $filters['scheme_id']));
        }
        if (! empty($filters['search'])) {
            $search = '%'.addcslashes((string) $filters['search'], '%_\\').'%';
            $query->where(function ($inner) use ($search): void {
                $inner->where('name', 'like', $search)
                    ->orWhere('unique_asset_id', 'like', $search)
                    ->orWhere('serial_number', 'like', $search)
                    ->orWhere('location', 'like', $search);
            });
        }

        return $query;
    }

    private function nextAssetId(?string $categoryCode): string
    {
        $setting = AssetNumberingSetting::query()->lockForUpdate()->first() ?: AssetNumberingSetting::query()->create(['prefix' => 'NND', 'next_sequence' => 1]);
        $code = $setting->prefix.'-'.($categoryCode ?: 'AST').'-'.str_pad((string) $setting->next_sequence, 3, '0', STR_PAD_LEFT);
        $setting->forceFill(['next_sequence' => $setting->next_sequence + 1])->save();

        return $code;
    }

    private function assetCard(Asset $asset, ?User $user = null): array
    {
        $asset->loadMissing(['category', 'center.scheme', 'assetLocation', 'domainLabEquipment']);

        return [
            'id' => $asset->id,
            'name' => $asset->name,
            'unique_asset_id' => $asset->unique_asset_id,
            'qr_token' => $asset->qr_token,
            'centre' => $asset->center?->name,
            'center_id' => $asset->center_id,
            'project' => $asset->center?->scheme?->name,
            'category' => $asset->category?->name,
            'asset_category_id' => $asset->asset_category_id,
            'location' => $asset->assetLocation?->name ?? $asset->location,
            'asset_location_id' => $asset->asset_location_id,
            'condition' => $asset->condition,
            'condition_style' => AssetCatalog::conditions()[$asset->condition] ?? null,
            'allocation_status' => $asset->allocation_status,
            'transfer_status' => $asset->transfer_status,
            'lifecycle' => $asset->lifecycle,
            'quantity' => $asset->quantity,
            'available_quantity' => $asset->available_quantity,
            'working_quantity' => $asset->working_quantity,
            'non_working_quantity' => $asset->non_working_quantity,
            'under_repair_quantity' => $asset->under_repair_quantity,
            'tracking_mode' => $asset->tracking_mode,
            'brand' => $asset->brand,
            'model' => $asset->model,
            'serial_number' => $asset->serial_number,
            'warranty_expires_on' => optional($asset->warranty_expires_on)?->toDateString(),
            'photo_path' => $asset->photo_path,
            'required_quantity' => $asset->required_quantity,
            'physical_shortage' => $asset->required_quantity !== null ? max(0, (int) $asset->required_quantity - (int) $asset->quantity) : null,
            'working_shortage' => $asset->required_quantity !== null ? max(0, (int) $asset->required_quantity - (int) $asset->working_quantity) : null,
            'job_role' => $asset->job_role,
            'qp_code' => $asset->qp_code,
            'unit' => $asset->unit,
            'domain_lab_equipment_id' => $asset->domain_lab_equipment_id,
            'last_verified_at' => optional($asset->last_verified_at)?->toDateTimeString(),
            'remarks' => $asset->remarks,
        ];
    }

    /** @param  array{working: int, non_working: int, under_repair: int}  $counts */
    public function dominantConditionPublic(array $counts): string
    {
        return $this->dominantCondition($counts);
    }

    /** @return list<array{serial_number: ?string, condition: string}> */
    private function individualUnits(string $mode, int $quantity, array $input): array
    {
        if ($mode !== 'individual') {
            return [];
        }
        $serials = $input['serial_numbers'] ?? null;
        if (is_string($serials)) {
            $serials = preg_split('/[\r\n,]+/', $serials) ?: [];
        }
        $conditions = $input['unit_conditions'] ?? [];
        $units = [];
        for ($i = 0; $i < $quantity; $i++) {
            $units[] = [
                'serial_number' => is_array($serials) ? (trim((string) ($serials[$i] ?? '')) ?: null) : ($i === 0 ? ($input['serial_number'] ?? null) : null),
                'condition' => is_array($conditions) ? (($conditions[$i] ?? null) ?: ($input['condition'] ?? 'working')) : ($input['condition'] ?? 'working'),
            ];
        }

        return $units;
    }

    /** @return array{working: int, non_working: int, under_repair: int} */
    private function conditionQuantities(string $mode, int $quantity, array $input): array
    {
        if ($mode === 'bulk' && (isset($input['working_quantity']) || isset($input['non_working_quantity']) || isset($input['under_repair_quantity']))) {
            $counts = [
                'working' => max(0, (int) ($input['working_quantity'] ?? 0)),
                'non_working' => max(0, (int) ($input['non_working_quantity'] ?? 0)),
                'under_repair' => max(0, (int) ($input['under_repair_quantity'] ?? 0)),
            ];
            if (array_sum($counts) !== $quantity) {
                throw ValidationException::withMessages(['quantity' => 'Working, Non-Working and Under Repair quantities must equal the registered quantity.']);
            }

            return $counts;
        }
        $condition = $input['condition'] ?? 'working';

        return [
            'working' => $condition === 'working' ? $quantity : 0,
            'non_working' => $condition === 'non_working' ? $quantity : 0,
            'under_repair' => $condition === 'under_repair' ? $quantity : 0,
        ];
    }

    /** @param  array{working: int, non_working: int, under_repair: int}  $counts */
    private function dominantCondition(array $counts): string
    {
        if ($counts['under_repair'] > 0 && $counts['working'] === 0 && $counts['non_working'] === 0) {
            return 'under_repair';
        }
        if ($counts['non_working'] > 0 && $counts['working'] === 0) {
            return 'non_working';
        }

        return 'working';
    }

    private function resolveLocation(int $centerId, array $input): ?AssetLocation
    {
        if (empty($input['asset_location_id'])) {
            return null;
        }
        $location = AssetLocation::query()->whereKey((int) $input['asset_location_id'])->where('center_id', $centerId)->where('is_active', true)->first();
        if (! $location instanceof AssetLocation) {
            throw ValidationException::withMessages(['asset_location_id' => 'Select a location that belongs to the selected centre.']);
        }

        return $location;
    }

    private function storeUpload(mixed $file, string $folder): ?string
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }

        return $file->store($folder, 'public');
    }

    private function syncCondition(Asset $asset, string $condition): void
    {
        $quantity = max(1, (int) $asset->quantity);
        $asset->forceFill([
            'condition' => $condition,
            'working_quantity' => $condition === 'working' ? $quantity : 0,
            'non_working_quantity' => $condition === 'non_working' ? $quantity : 0,
            'under_repair_quantity' => $condition === 'under_repair' ? $quantity : 0,
        ])->save();
    }

    /**
     * @return array{0: ExpenseClaim, 1: ?ExpenseItem, 2: array<string, mixed>}
     */
    private function prepareExpenseRegistration(User $user, int $centerId, int $quantity, array $input): array
    {
        $claim = ExpenseClaim::query()->with(['items', 'vendor'])->findOrFail((int) ($input['expense_claim_id'] ?? 0));
        abort_unless((int) $claim->center_id === $centerId, 422, 'The expense claim must belong to the selected centre.');
        $this->access->assertCanViewCenter($user, (int) $claim->center_id);
        abort_unless(in_array($claim->payment_status, [ExpensePaymentStatus::Paid, ExpensePaymentStatus::SettledViaWallet], true), 422, 'Only paid or settled asset expense claims can register assets.');
        $item = null;
        if (! empty($input['expense_item_id'])) {
            $item = $claim->items->firstWhere('id', (int) $input['expense_item_id']);
            abort_unless($item instanceof ExpenseItem, 422, 'Select an expense line from the chosen claim.');
        }
        $classification = $item?->expense_classification ?? $claim->expense_classification;
        abort_unless($classification === ExpenseClassification::Asset, 422, 'Only asset expense claims can register assets.');

        $links = AssetExpenseLink::query()->where('expense_claim_id', $claim->id)
            ->when($item, fn ($query) => $query->where('expense_item_id', $item->id));
        $usedAmount = (float) (clone $links)->sum('allocated_amount');
        $limitAmount = (float) ($item?->amount ?? $claim->total_amount);
        $amount = (float) ($input['purchase_amount'] ?? $limitAmount);
        if ($amount <= 0 || ($usedAmount + $amount) - $limitAmount > 0.009) {
            throw ValidationException::withMessages(['purchase_amount' => 'Registered purchase amount cannot exceed the remaining expense amount.']);
        }

        $input['purchased_on'] = $input['purchased_on'] ?? optional($item?->expense_date ?? $claim->items->first()?->expense_date)?->toDateString();
        $input['purchase_amount'] = number_format($amount, 2, '.', '');
        $input['supplier'] = $input['supplier'] ?? $claim->vendor?->name;
        $input['invoice_reference'] = $input['invoice_reference'] ?? $claim->claimNumber();
        $input['name'] = $input['name'] ?? ($item?->description ?: 'Asset from '.$claim->claimNumber());

        return [$claim, $item, $input];
    }

    /** @return array<string, mixed> */
    private function expenseClaimCard(ExpenseClaim $claim): array
    {
        $links = AssetExpenseLink::query()->where('expense_claim_id', $claim->id)->get();

        return [
            'id' => $claim->id,
            'claim_number' => $claim->claimNumber(),
            'center_id' => $claim->center_id,
            'centre' => $claim->center?->name,
            'purchase_amount' => $claim->total_amount,
            'allocated_amount' => number_format((float) $links->sum('allocated_amount'), 2, '.', ''),
            'remaining_amount' => number_format(max(0, (float) $claim->total_amount - (float) $links->sum('allocated_amount')), 2, '.', ''),
            'registered_quantity' => (int) $links->sum('quantity'),
            'supplier' => $claim->vendor?->name,
            'purchased_on' => optional($claim->items->first()?->expense_date)?->toDateString(),
            'payment_status' => $claim->payment_status?->value,
            'items' => $claim->items->map(fn (ExpenseItem $item) => [
                'id' => $item->id,
                'description' => $item->description,
                'amount' => $item->amount,
                'expense_date' => optional($item->expense_date)?->toDateString(),
                'classification' => $item->expense_classification?->value,
            ])->all(),
        ];
    }

    private function audit(User $user, Asset $asset, string $action, array $context): void
    {
        AssetAuditLog::query()->create([
            'asset_id' => $asset->id,
            'center_id' => $asset->center_id,
            'actor_user_id' => $user->id,
            'action' => $action,
            'context' => $context,
        ]);
    }
}
