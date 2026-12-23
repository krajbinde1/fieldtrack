<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetAllocation extends Model
{
    protected $fillable = [
        'asset_id', 'center_id', 'assignee_type', 'admission_id', 'employee_id', 'inspection_batch_id',
        'allocated_on', 'condition_at_issue', 'quantity', 'expected_return_on', 'returned_on',
        'condition_at_return', 'status', 'evidence_path', 'remarks', 'allocated_by_user_id', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'allocated_on' => 'date',
            'expected_return_on' => 'date',
            'returned_on' => 'date',
        ];
    }

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
    public function admission(): BelongsTo { return $this->belongsTo(Admission::class); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
}
