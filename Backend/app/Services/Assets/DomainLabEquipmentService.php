<?php

namespace App\Services\Assets;

use App\Models\Admission;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Center;
use App\Models\DomainLabEquipment;
use App\Models\InspectionBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class DomainLabEquipmentService
{
    public function __construct(
        private readonly AssetAccessService $access,
        private readonly AssetMasterService $master,
    ) {}

    /** @return list<array<string, mixed>> */
    public function masters(?string $jobRole = null, bool $activeOnly = false): array
    {
        $query = DomainLabEquipment::query()->orderBy('job_role')->orderBy('equipment_name');
        if ($jobRole) {
            $query->whereRaw('LOWER(job_role) = ?', [strtolower($jobRole)]);
        }
        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get()->map(fn (DomainLabEquipment $row) => $this->masterCard($row))->all();
    }

    public function saveMaster(User $user, array $input, ?DomainLabEquipment $existing = null): DomainLabEquipment
    {
        abort_unless($this->access->canConfigure($user), 403);
        $jobRole = trim((string) ($input['job_role'] ?? $existing?->job_role ?? ''));
        $name = trim((string) ($input['equipment_name'] ?? $existing?->equipment_name ?? ''));
        abort_if($jobRole === '' || $name === '', 422, 'Job Role and Equipment Name are required.');
        if (! array_key_exists('required_quantity', $input) && ! $existing) {
            throw ValidationException::withMessages(['required_quantity' => 'Required Quantity must come from the approved equipment list.']);
        }
        $required = array_key_exists('required_quantity', $input)
            ? (int) $input['required_quantity']
            : (int) $existing?->required_quantity;
        if ($required < 1) {
            throw ValidationException::withMessages(['required_quantity' => 'Required Quantity must come from the approved equipment list.']);
        }

        $payload = [
            'job_role' => $jobRole,
            'qp_code' => filled($input['qp_code'] ?? null) ? trim((string) $input['qp_code']) : ($existing?->qp_code),
            'equipment_name' => $name,
            'specification' => array_key_exists('specification', $input) ? (trim((string) $input['specification']) ?: null) : $existing?->specification,
            'required_quantity' => $required,
            'unit' => filled($input['unit'] ?? null) ? trim((string) $input['unit']) : ($existing?->unit ?: 'Nos'),
            'training_capacity' => array_key_exists('training_capacity', $input)
                ? (filled($input['training_capacity']) ? (int) $input['training_capacity'] : null)
                : $existing?->training_capacity,
            'is_active' => array_key_exists('is_active', $input) ? (bool) $input['is_active'] : ($existing?->is_active ?? true),
        ];

        $duplicate = DomainLabEquipment::query()
            ->whereRaw('LOWER(job_role) = ?', [strtolower($jobRole)])
            ->whereRaw('LOWER(equipment_name) = ?', [strtolower($name)])
            ->when($payload['qp_code'], fn ($query) => $query->where('qp_code', $payload['qp_code']), fn ($query) => $query->whereNull('qp_code'))
            ->when($payload['training_capacity'], fn ($query) => $query->where('training_capacity', $payload['training_capacity']), fn ($query) => $query->whereNull('training_capacity'))
            ->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['equipment_name' => 'This equipment is already on the approved list for the Job Role.']);
        }

        if ($existing instanceof DomainLabEquipment) {
            $existing->forceFill($payload)->save();

            return $existing->fresh();
        }

        return DomainLabEquipment::query()->create($payload);
    }

    public function importMasters(User $user, UploadedFile $file): array
    {
        abort_unless($this->access->canConfigure($user), 403);
        $spreadsheet = IOFactory::load($file->getRealPath());
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        $header = array_map(fn ($value) => strtolower(trim((string) $value)), $rows[0] ?? []);
        $map = [
            'job_role' => $this->headerIndex($header, ['job role / trade', 'job role', 'trade', 'trade name']),
            'qp_code' => $this->headerIndex($header, ['qp code', 'qp']),
            'equipment_name' => $this->headerIndex($header, ['equipment name', 'equipment']),
            'specification' => $this->headerIndex($header, ['equipment specification', 'specification']),
            'required_quantity' => $this->headerIndex($header, ['required quantity', 'required qty', 'quantity']),
            'unit' => $this->headerIndex($header, ['unit']),
            'training_capacity' => $this->headerIndex($header, ['training capacity', 'capacity']),
        ];
        if ($map['job_role'] === null || $map['equipment_name'] === null || $map['required_quantity'] === null) {
            throw ValidationException::withMessages(['file' => 'The Excel file must include Job Role / Trade, Equipment Name and Required Quantity.']);
        }

        $created = 0;
        $updated = 0;
        foreach (array_slice($rows, 1) as $row) {
            $jobRole = trim((string) ($row[$map['job_role']] ?? ''));
            $name = trim((string) ($row[$map['equipment_name']] ?? ''));
            $required = (int) ($row[$map['required_quantity']] ?? 0);
            if ($jobRole === '' || $name === '' || $required < 1) {
                continue;
            }
            $qp = $map['qp_code'] !== null ? trim((string) ($row[$map['qp_code']] ?? '')) : '';
            $capacity = $map['training_capacity'] !== null && filled($row[$map['training_capacity']] ?? null)
                ? (int) $row[$map['training_capacity']]
                : null;
            $existing = DomainLabEquipment::query()
                ->whereRaw('LOWER(job_role) = ?', [strtolower($jobRole)])
                ->whereRaw('LOWER(equipment_name) = ?', [strtolower($name)])
                ->when($qp !== '', fn ($query) => $query->where('qp_code', $qp), fn ($query) => $query->whereNull('qp_code'))
                ->when($capacity, fn ($query) => $query->where('training_capacity', $capacity), fn ($query) => $query->whereNull('training_capacity'))
                ->first();
            $this->saveMaster($user, [
                'job_role' => $jobRole,
                'qp_code' => $qp !== '' ? $qp : null,
                'equipment_name' => $name,
                'specification' => $map['specification'] !== null ? ($row[$map['specification']] ?? null) : null,
                'required_quantity' => $required,
                'unit' => $map['unit'] !== null ? ($row[$map['unit']] ?? 'Nos') : 'Nos',
                'training_capacity' => $capacity,
                'is_active' => true,
            ], $existing);
            $existing ? $updated++ : $created++;
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /** @return list<array{job_role: string, qp_code: ?string, training_capacity: ?int}> */
    public function jobRolesForCenter(User $user, int $centerId): array
    {
        $this->access->assertCanViewCenter($user, $centerId);
        $roles = [];
        foreach (InspectionBatch::query()->where('center_id', $centerId)->whereNotNull('trade_name')->where('trade_name', '!=', '')->get(['trade_name', 'qp_code', 'approved_capacity']) as $batch) {
            $key = strtolower(trim((string) $batch->trade_name)).'|'.trim((string) $batch->qp_code);
            $roles[$key] = [
                'job_role' => trim((string) $batch->trade_name),
                'qp_code' => filled($batch->qp_code) ? trim((string) $batch->qp_code) : null,
                'training_capacity' => $batch->approved_capacity ? (int) $batch->approved_capacity : null,
            ];
        }
        foreach (Admission::query()->where('center_id', $centerId)->whereNotNull('trade_name')->where('trade_name', '!=', '')->distinct()->pluck('trade_name') as $trade) {
            $key = strtolower(trim((string) $trade)).'|';
            $roles[$key] ??= [
                'job_role' => trim((string) $trade),
                'qp_code' => null,
                'training_capacity' => Center::query()->whereKey($centerId)->value('approved_capacity'),
            ];
        }

        return array_values($roles);
    }

    /** @return list<array<string, mixed>> */
    public function approvedList(User $user, int $centerId, string $jobRole, ?string $qpCode = null): array
    {
        $this->access->assertCanViewCenter($user, $centerId);
        $capacity = $this->capacityFor($centerId, $jobRole);
        $rows = DomainLabEquipment::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(job_role) = ?', [strtolower($jobRole)])
            ->when($qpCode, fn ($query) => $query->where(function ($inner) use ($qpCode) {
                $inner->where('qp_code', $qpCode)->orWhereNull('qp_code');
            }))
            ->orderBy('equipment_name')
            ->get();

        $capacityRows = $rows->filter(fn (DomainLabEquipment $row) => $capacity && (int) $row->training_capacity === $capacity);
        $applicable = $capacityRows->isNotEmpty()
            ? $capacityRows
            : $rows->filter(fn (DomainLabEquipment $row) => $row->training_capacity === null);

        $registered = Asset::query()
            ->where('center_id', $centerId)
            ->where('lifecycle', 'active')
            ->whereIn('domain_lab_equipment_id', $applicable->pluck('id'))
            ->pluck('id', 'domain_lab_equipment_id');

        return $applicable->map(fn (DomainLabEquipment $row) => $this->masterCard($row) + [
            'already_registered' => $registered->has($row->id),
            'asset_id' => $registered[$row->id] ?? null,
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public function centreEquipment(User $user, array $filters = []): array
    {
        $this->master->ensureSeeded();
        $centerIds = $this->access->centerQuery($user)->pluck('id')->all() ?: [0];
        if (! empty($filters['center_id'])) {
            $this->access->assertCanViewCenter($user, (int) $filters['center_id']);
            $centerIds = [(int) $filters['center_id']];
        }

        $query = Asset::query()
            ->with(['center', 'assetLocation', 'domainLabEquipment', 'category'])
            ->whereIn('center_id', $centerIds)
            ->where('lifecycle', 'active')
            ->whereNotNull('domain_lab_equipment_id');
        if (! empty($filters['job_role'])) {
            $query->whereRaw('LOWER(job_role) = ?', [strtolower((string) $filters['job_role'])]);
        }

        return $query->orderBy('center_id')->orderBy('job_role')->orderBy('name')->get()
            ->map(fn (Asset $asset) => $this->equipmentCard($asset))
            ->all();
    }

    public function register(User $user, array $input, AssetService $assets): Asset
    {
        abort_unless($this->access->canRegister($user), 403);
        $this->master->ensureSeeded();
        $center = $this->access->assertCanViewCenter($user, (int) $input['center_id']);
        $equipment = DomainLabEquipment::query()->whereKey((int) ($input['domain_lab_equipment_id'] ?? 0))->where('is_active', true)->first();
        if (! $equipment instanceof DomainLabEquipment) {
            throw ValidationException::withMessages(['domain_lab_equipment_id' => 'Select equipment from the approved Equipment Master.']);
        }
        $jobRole = trim((string) ($input['job_role'] ?? $equipment->job_role));
        if (strcasecmp($jobRole, $equipment->job_role) !== 0) {
            throw ValidationException::withMessages(['job_role' => 'Select a Job Role that matches the approved equipment list.']);
        }
        $availableRoles = collect($this->jobRolesForCenter($user, $center->id))->pluck('job_role')->map(fn ($role) => strtolower((string) $role));
        if ($availableRoles->isNotEmpty() && ! $availableRoles->contains(strtolower($jobRole))) {
            throw ValidationException::withMessages(['job_role' => 'Select a Job Role available at the assigned centre.']);
        }
        if (Asset::query()->where('center_id', $center->id)->where('domain_lab_equipment_id', $equipment->id)->where('lifecycle', 'active')->exists()) {
            throw ValidationException::withMessages(['domain_lab_equipment_id' => 'This equipment is already registered for the centre. Update the existing quantity instead.']);
        }

        $actual = max(0, (int) ($input['quantity'] ?? $input['actual_quantity'] ?? 0));
        $counts = $this->validatedCounts($actual, $input);
        $categoryId = AssetCategory::query()->where('code', 'LAB')->value('id');
        abort_unless($categoryId, 422, 'Domain Lab Equipment category is not available.');

        return $assets->register($user, [
            'center_id' => $center->id,
            'asset_category_id' => $categoryId,
            'asset_location_id' => $input['asset_location_id'] ?? null,
            'tracking_mode' => 'bulk',
            'name' => $equipment->equipment_name,
            'quantity' => $actual,
            'working_quantity' => $counts['working'],
            'non_working_quantity' => $counts['non_working'],
            'under_repair_quantity' => $counts['under_repair'],
            'condition' => $assets->dominantConditionPublic($counts),
            'photo' => $input['photo'] ?? null,
            'remarks' => $input['remarks'] ?? null,
            'required_quantity' => $equipment->required_quantity,
            'domain_lab_equipment_id' => $equipment->id,
            'job_role' => $equipment->job_role,
            'qp_code' => $equipment->qp_code,
            'unit' => $equipment->unit,
            'allow_zero_quantity' => $actual === 0,
        ]);
    }

    public function updateQuantities(User $user, Asset $asset, array $input): Asset
    {
        abort_unless($this->access->canUpdatePhysical($user), 403);
        $this->access->assertCanViewAsset($user, $asset);
        abort_unless($asset->domain_lab_equipment_id, 422, 'Select a Domain Lab Equipment record.');
        $actual = max(0, (int) ($input['quantity'] ?? $input['actual_quantity'] ?? $asset->quantity));
        $counts = $this->validatedCounts($actual, $input);
        $asset->forceFill([
            'quantity' => $actual,
            'available_quantity' => $actual,
            'working_quantity' => $counts['working'],
            'non_working_quantity' => $counts['non_working'],
            'under_repair_quantity' => $counts['under_repair'],
            'condition' => $counts['under_repair'] > 0 && $counts['working'] === 0 && $counts['non_working'] === 0
                ? 'under_repair'
                : ($counts['non_working'] > 0 && $counts['working'] === 0 ? 'non_working' : 'working'),
            'remarks' => array_key_exists('remarks', $input) ? ($input['remarks'] ?: $asset->remarks) : $asset->remarks,
        ])->save();

        return $asset->fresh(['center', 'assetLocation', 'domainLabEquipment', 'category']);
    }

    /** @return array<string, mixed> */
    public function inspectionReference(int $centerId): array
    {
        $rows = Asset::query()
            ->with(['domainLabEquipment', 'center'])
            ->where('center_id', $centerId)
            ->where('lifecycle', 'active')
            ->whereNotNull('domain_lab_equipment_id')
            ->orderBy('job_role')
            ->orderBy('name')
            ->get()
            ->map(fn (Asset $asset) => $this->equipmentCard($asset))
            ->all();

        return [
            'equipment' => $rows,
            'note' => 'Domain Lab Equipment quantities are a reference only. The inspector must independently verify the equipment before recording inspection answers.',
        ];
    }

    /** @return array<string, mixed> */
    public function equipmentCard(Asset $asset): array
    {
        $required = (int) ($asset->required_quantity ?? $asset->domainLabEquipment?->required_quantity ?? 0);
        $actual = (int) $asset->quantity;
        $working = (int) $asset->working_quantity;
        $physicalShortage = max(0, $required - $actual);
        $workingShortage = max(0, $required - $working);
        $status = $actual <= 0
            ? 'Not Available'
            : (($actual >= $required && $working >= $required) ? 'Available' : 'Partial Availability');

        return [
            'id' => $asset->id,
            'center_id' => $asset->center_id,
            'centre' => $asset->center?->name,
            'job_role' => $asset->job_role,
            'qp_code' => $asset->qp_code,
            'equipment_name' => $asset->name,
            'specification' => $asset->domainLabEquipment?->specification,
            'required_quantity' => $required,
            'actual_quantity' => $actual,
            'working_quantity' => $working,
            'non_working_quantity' => (int) $asset->non_working_quantity,
            'under_repair_quantity' => (int) $asset->under_repair_quantity,
            'physical_shortage' => $physicalShortage,
            'working_shortage' => $workingShortage,
            'status' => $status,
            'unit' => $asset->unit ?: ($asset->domainLabEquipment?->unit ?? 'Nos'),
            'location' => $asset->assetLocation?->name ?? $asset->location,
            'unique_asset_id' => $asset->unique_asset_id,
            'last_verified_at' => optional($asset->last_verified_at)?->toDateTimeString(),
            'photo_path' => $asset->photo_path,
            'remarks' => $asset->remarks,
            'domain_lab_equipment_id' => $asset->domain_lab_equipment_id,
        ];
    }

    /** @return array{working: int, non_working: int, under_repair: int} */
    private function validatedCounts(int $actual, array $input): array
    {
        $counts = [
            'working' => max(0, (int) ($input['working_quantity'] ?? 0)),
            'non_working' => max(0, (int) ($input['non_working_quantity'] ?? 0)),
            'under_repair' => max(0, (int) ($input['under_repair_quantity'] ?? 0)),
        ];
        if (array_sum($counts) !== $actual) {
            throw ValidationException::withMessages(['quantity' => 'Working, Non-Working and Under Repair quantities must equal Actual Available Quantity.']);
        }

        return $counts;
    }

    private function capacityFor(int $centerId, string $jobRole): ?int
    {
        $batchCapacity = InspectionBatch::query()
            ->where('center_id', $centerId)
            ->whereRaw('LOWER(trade_name) = ?', [strtolower($jobRole)])
            ->whereNotNull('approved_capacity')
            ->orderByDesc('approved_capacity')
            ->value('approved_capacity');
        if ($batchCapacity) {
            return (int) $batchCapacity;
        }
        $centerCapacity = Center::query()->whereKey($centerId)->value('approved_capacity');

        return $centerCapacity ? (int) $centerCapacity : null;
    }

    /** @return array<string, mixed> */
    private function masterCard(DomainLabEquipment $row): array
    {
        return [
            'id' => $row->id,
            'job_role' => $row->job_role,
            'qp_code' => $row->qp_code,
            'equipment_name' => $row->equipment_name,
            'specification' => $row->specification,
            'required_quantity' => $row->required_quantity,
            'unit' => $row->unit,
            'training_capacity' => $row->training_capacity,
            'is_active' => $row->is_active,
        ];
    }

    /** @param  list<string>  $header */
    private function headerIndex(array $header, array $aliases): ?int
    {
        foreach ($aliases as $alias) {
            $index = array_search($alias, $header, true);
            if ($index !== false) {
                return (int) $index;
            }
        }

        return null;
    }
}
