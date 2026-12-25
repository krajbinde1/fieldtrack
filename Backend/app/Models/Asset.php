<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    protected $fillable = [
        'center_id', 'asset_category_id', 'asset_type_id', 'asset_location_id', 'tracking_mode', 'name', 'brand', 'model',
        'serial_number', 'unique_asset_id', 'qr_token', 'registered_on', 'quantity', 'available_quantity',
        'working_quantity', 'non_working_quantity', 'under_repair_quantity',
        'location', 'purchased_on', 'purchase_amount', 'supplier', 'invoice_reference', 'warranty_expires_on', 'condition',
        'allocation_status', 'transfer_status', 'lifecycle', 'invoice_path', 'photo_path', 'remarks',
        'sop_form', 'required_quantity', 'asset_source',
        'domain_lab_equipment_id', 'job_role', 'qp_code', 'unit', 'last_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'registered_on' => 'date',
            'purchased_on' => 'date',
            'warranty_expires_on' => 'date',
            'last_verified_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
    public function category(): BelongsTo { return $this->belongsTo(AssetCategory::class, 'asset_category_id'); }
    public function type(): BelongsTo { return $this->belongsTo(AssetType::class, 'asset_type_id'); }
    public function assetLocation(): BelongsTo { return $this->belongsTo(AssetLocation::class, 'asset_location_id'); }
    public function expenseLinks(): HasMany { return $this->hasMany(AssetExpenseLink::class); }
    public function allocations(): HasMany { return $this->hasMany(AssetAllocation::class); }
    public function transfers(): HasMany { return $this->hasMany(AssetTransfer::class); }
    public function repairs(): HasMany { return $this->hasMany(AssetRepair::class); }
    public function verifications(): HasMany { return $this->hasMany(AssetStockVerification::class); }
    public function domainLabEquipment(): BelongsTo { return $this->belongsTo(DomainLabEquipment::class, 'domain_lab_equipment_id'); }
}
