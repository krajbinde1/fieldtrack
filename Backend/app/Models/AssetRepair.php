<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetRepair extends Model
{
    protected $fillable = [
        'asset_id', 'center_id', 'breakdown_on', 'problem', 'photo_path', 'reported_by_user_id',
        'vendor', 'estimated_cost', 'actual_cost', 'repair_started_on', 'expected_completion_on',
        'actual_completion_on', 'invoice_path', 'warranty_claim_status', 'status', 'final_condition',
        'expense_claim_id', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'breakdown_on' => 'date',
            'repair_started_on' => 'date',
            'expected_completion_on' => 'date',
            'actual_completion_on' => 'date',
        ];
    }

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
    public function expenseClaim(): BelongsTo { return $this->belongsTo(ExpenseClaim::class); }
}
