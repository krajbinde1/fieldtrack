<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudentEntitlementType extends Model
{
    protected $fillable = ['code', 'name', 'requires_acknowledgement', 'links_asset_allocation', 'is_active'];

    protected function casts(): array
    {
        return [
            'requires_acknowledgement' => 'boolean',
            'links_asset_allocation' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
