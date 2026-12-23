<?php

namespace App\Services\StudentBatch;

use App\Models\StudentEntitlementType;
use App\Support\StudentBatch\StudentBatchCatalog;

final class StudentBatchMasterService
{
    public function ensureSeeded(): void
    {
        foreach (StudentBatchCatalog::defaultEntitlements() as $row) {
            StudentEntitlementType::query()->firstOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'requires_acknowledgement' => $row['acknowledgement'],
                    'links_asset_allocation' => $row['asset'],
                    'is_active' => true,
                ],
            );
        }
    }
}
