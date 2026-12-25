<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetStockVerification extends Model
{
    protected $fillable = [
        'asset_id', 'center_id', 'registered_quantity', 'physical_quantity', 'working_quantity',
        'non_working_quantity', 'under_repair_quantity', 'allocated_quantity', 'missing_quantity',
        'variance', 'verified_on', 'verified_at', 'verified_by_user_id', 'remarks', 'evidence_path', 'discrepancy_status',
    ];

    protected function casts(): array
    {
        return ['verified_on' => 'date', 'verified_at' => 'datetime'];
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
}
