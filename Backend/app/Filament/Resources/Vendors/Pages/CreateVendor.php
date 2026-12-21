<?php

namespace App\Filament\Resources\Vendors\Pages;

use App\Filament\Resources\Vendors\VendorResource;
use App\Models\Vendor;
use App\Services\Vendors\VendorService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVendor extends CreateRecord
{
    protected static string $resource = VendorResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $centerIds = is_array($data['centers'] ?? null)
            ? array_values(array_filter(array_map('intval', $data['centers'])))
            : [];
        if ($centerIds !== []) {
            $data['center_ids'] = $centerIds;
        }

        return app(VendorService::class)->create($user, $data, $centerIds[0] ?? null);
    }
}