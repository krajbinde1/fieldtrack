<?php

namespace App\Services\Assets;

use App\Models\AssetCategory;
use App\Models\AssetNumberingSetting;
use App\Support\Assets\AssetCatalog;

final class AssetMasterService
{
    public function ensureSeeded(): void
    {
        foreach (AssetCatalog::defaultCategories() as $index => $row) {
            AssetCategory::query()->firstOrCreate(
                ['code' => $row['code']],
                ['name' => $row['name'], 'is_active' => true, 'sort_order' => $index + 1],
            );
        }

        AssetNumberingSetting::query()->firstOrCreate([], ['prefix' => 'NND', 'next_sequence' => 1]);
    }
}
