<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentEntitlementDistribution extends Model
{
    protected $fillable = [
        'admission_id', 'inspection_batch_id', 'student_entitlement_type_id', 'required_quantity',
        'distributed_quantity', 'distributed_on', 'distributed_by_user_id', 'asset_allocation_id',
        'evidence_path', 'acknowledged', 'idempotency_key', 'remarks',
    ];

    protected function casts(): array
    {
        return ['distributed_on' => 'date', 'acknowledged' => 'boolean'];
    }

    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function type(): BelongsTo { return $this->belongsTo(StudentEntitlementType::class, 'student_entitlement_type_id'); }
    public function allocation(): BelongsTo { return $this->belongsTo(AssetAllocation::class, 'asset_allocation_id'); }
}
