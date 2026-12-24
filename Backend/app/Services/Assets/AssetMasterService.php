<?php

namespace App\Services\Assets;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetNumberingSetting;
use App\Support\Assets\AssetCatalog;

final class AssetMasterService
{
    public function ensureSeeded(): void
    {
        foreach (AssetCatalog::defaultCategories() as $index => $row) {
            $category = AssetCategory::query()->firstOrCreate(
                ['code' => $row['code']],
                ['name' => $row['name'], 'is_active' => true, 'sort_order' => $index + 1],
            );
            if ($category->name !== $row['name'] || (int) $category->sort_order !== $index + 1) {
                $duplicateName = AssetCategory::query()
                    ->whereRaw('LOWER(name) = ?', [strtolower($row['name'])])
                    ->where('id', '!=', $category->id)
                    ->exists();
                $category->forceFill([
                    'name' => $duplicateName ? $category->name : $row['name'],
                    'sort_order' => $index + 1,
                ])->save();
            }
        }

        AssetNumberingSetting::query()->firstOrCreate([], ['prefix' => 'NND', 'next_sequence' => 1]);

        Asset::query()
            ->where('working_quantity', 0)
            ->where('non_working_quantity', 0)
            ->where('under_repair_quantity', 0)
            ->orderBy('id')
            ->each(function (Asset $asset): void {
                $quantity = max(1, (int) $asset->quantity);
                $asset->forceFill([
                    'working_quantity' => $asset->condition === 'working' ? $quantity : 0,
                    'non_working_quantity' => $asset->condition === 'non_working' ? $quantity : 0,
                    'under_repair_quantity' => $asset->condition === 'under_repair' ? $quantity : 0,
                ])->save();
            });
    }
}
