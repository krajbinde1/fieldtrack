<?php

namespace App\Services\Vendors;

use App\Models\Center;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorService
{
    public function queryFor(User $user, ?int $centerId = null, ?string $search = null): Builder
    {
        $centerIds = $this->visibleCenterIds($user);
        if ($centerIds === []) {
            return Vendor::query()->whereRaw('1 = 0');
        }

        $query = Vendor::query()
            ->where('is_active', true)
            ->whereHas('centers', fn (Builder $inner): Builder => $inner->whereIn('centers.id', $centerIds))
            ->orderBy('name');

        if ($centerId !== null) {
            $query->whereHas('centers', fn (Builder $inner): Builder => $inner->where('centers.id', $centerId));
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($search)).'%';
            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('name', 'like', $term)
                    ->orWhere('mobile', 'like', $term)
                    ->orWhere('gstin', 'like', $term);
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(User $user, array $payload, ?int $centerId = null): Vendor
    {
        $centers = $this->resolveCentersForCreate($user, $payload, $centerId);
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'Vendor / company name is required.']);
        }

        $duplicate = Vendor::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->whereHas('centers', fn (Builder $q): Builder => $q->whereIn('centers.id', $centers->pluck('id')))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'A vendor with this name already exists for the selected center.',
            ]);
        }

        return DB::transaction(function () use ($user, $payload, $name, $centers): Vendor {
            $vendor = Vendor::query()->create([
                'name' => $name,
                'contact_person' => $this->nullable($payload['contact_person'] ?? null),
                'mobile' => $this->nullable($payload['mobile'] ?? null),
                'email' => $this->nullable($payload['email'] ?? null),
                'address' => $this->nullable($payload['address'] ?? null),
                'gstin' => $this->nullable($payload['gstin'] ?? null),
                'pan' => $this->nullable($payload['pan'] ?? null),
                'bank_account_holder' => $this->nullable($payload['bank_account_holder'] ?? null),
                'bank_name' => $this->nullable($payload['bank_name'] ?? null),
                'bank_account_number' => $this->nullable($payload['bank_account_number'] ?? null),
                'bank_ifsc' => $this->nullable($payload['bank_ifsc'] ?? null),
                'is_active' => true,
                'created_by_user_id' => $user->id,
                'updated_by_user_id' => $user->id,
            ]);
            $vendor->centers()->sync($centers->pluck('id')->all());
            VendorAuditLog::query()->create([
                'vendor_id' => $vendor->id,
                'user_id' => $user->id,
                'action' => 'created',
                'changes' => ['name' => $vendor->name],
            ]);

            return $vendor->fresh(['centers']);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(User $user, Vendor $vendor, array $payload): Vendor
    {
        $before = $vendor->only([
            'name', 'contact_person', 'mobile', 'email', 'address', 'gstin', 'pan',
            'bank_account_holder', 'bank_name', 'bank_account_number', 'bank_ifsc', 'is_active',
        ]);
        $centerIds = isset($payload['centers']) && is_array($payload['centers'])
            ? array_values(array_filter(array_map('intval', $payload['centers'])))
            : $vendor->centers()->pluck('centers.id')->all();

        $previousCenterIds = $vendor->centers()->pluck('centers.id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        sort($centerIds);

        return DB::transaction(function () use ($user, $vendor, $payload, $before, $centerIds, $previousCenterIds): Vendor {
            $vendor->update([
                'name' => trim((string) ($payload['name'] ?? $vendor->name)),
                'contact_person' => $this->nullable($payload['contact_person'] ?? $vendor->contact_person),
                'mobile' => $this->nullable($payload['mobile'] ?? $vendor->mobile),
                'email' => $this->nullable($payload['email'] ?? $vendor->email),
                'address' => $this->nullable($payload['address'] ?? $vendor->address),
                'gstin' => $this->nullable($payload['gstin'] ?? $vendor->gstin),
                'pan' => $this->nullable($payload['pan'] ?? $vendor->pan),
                'bank_account_holder' => $this->nullable($payload['bank_account_holder'] ?? $vendor->bank_account_holder),
                'bank_name' => $this->nullable($payload['bank_name'] ?? $vendor->bank_name),
                'bank_account_number' => $this->nullable($payload['bank_account_number'] ?? $vendor->bank_account_number),
                'bank_ifsc' => $this->nullable($payload['bank_ifsc'] ?? $vendor->bank_ifsc),
                'is_active' => (bool) ($payload['is_active'] ?? $vendor->is_active),
                'updated_by_user_id' => $user->id,
            ]);
            $vendor->centers()->sync($centerIds);
            $after = $vendor->fresh()->only(array_keys($before));
            $changes = [];
            foreach ($before as $key => $value) {
                if ((string) $value !== (string) ($after[$key] ?? '')) {
                    $changes[$key] = ['from' => $value, 'to' => $after[$key] ?? null];
                }
            }
            if ($previousCenterIds !== $centerIds) {
                $changes['center_ids'] = ['from' => $previousCenterIds, 'to' => $centerIds];
            }
            if ($changes !== []) {
                VendorAuditLog::query()->create([
                    'vendor_id' => $vendor->id,
                    'user_id' => $user->id,
                    'action' => isset($changes['is_active']) ? 'status_changed' : 'updated',
                    'changes' => $changes,
                ]);
            }

            return $vendor->fresh(['centers']);
        });
    }

    public function assertSelectableForCenter(User $user, int $vendorId, int $centerId): Vendor
    {
        $vendor = Vendor::query()
            ->whereKey($vendorId)
            ->where('is_active', true)
            ->whereHas('centers', fn (Builder $q): Builder => $q->where('centers.id', $centerId))
            ->first();
        if ($vendor === null) {
            throw ValidationException::withMessages([
                'vendor_id' => 'Choose an active vendor assigned to this center.',
            ]);
        }
        if (! in_array($centerId, $this->visibleCenterIds($user), true)) {
            abort(403, 'This center is outside your access.');
        }

        return $vendor;
    }

    /**
     * @return list<int>
     */
    public function visibleCenterIdsForReports(User $user): array
    {
        return $this->visibleCenterIds($user);
    }

    /**
     * @return list<int>
     */
    private function visibleCenterIds(User $user): array
    {
        if ($user->isAdmin() || $user->isDirector()) {
            return Center::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        }
        if ($user->isFinanceTeam()) {
            return $user->financeCenters()->pluck('centers.id')->map(fn ($id): int => (int) $id)->all();
        }
        if ($user->isCenterManager()) {
            return $user->managedCenters()->pluck('centers.id')->map(fn ($id): int => (int) $id)->all();
        }
        if ($user->isCenterCoordinator()) {
            return $user->coordinatedCenters()->pluck('centers.id')->map(fn ($id): int => (int) $id)->all();
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveCentersForCreate(User $user, array $payload, ?int $centerId): \Illuminate\Support\Collection
    {
        if (! $user->isCenterManager() && ! $user->isAdmin()) {
            abort(403, 'Only authorized center managers can create vendors from mobile.');
        }

        $ids = [];
        if ($centerId !== null) {
            $ids = [$centerId];
        } elseif (isset($payload['center_ids']) && is_array($payload['center_ids'])) {
            $ids = array_values(array_filter(array_map('intval', $payload['center_ids'])));
        }

        if ($ids === []) {
            throw ValidationException::withMessages(['center_id' => 'Select a center for this vendor.']);
        }

        $allowed = $this->visibleCenterIds($user);
        foreach ($ids as $id) {
            if (! in_array($id, $allowed, true)) {
                throw ValidationException::withMessages(['center_id' => 'You cannot assign vendors to this center.']);
            }
        }

        return Center::query()->whereIn('id', $ids)->get();
    }

    private function nullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}