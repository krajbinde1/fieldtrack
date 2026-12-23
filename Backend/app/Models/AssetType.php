<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetType extends Model
{
    protected $fillable = ['asset_category_id', 'name', 'tracking_mode', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function category(): BelongsTo { return $this->belongsTo(AssetCategory::class, 'asset_category_id'); }
}
