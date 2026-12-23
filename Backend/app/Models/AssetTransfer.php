<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssetTransfer extends Model
{
    protected $fillable = [
        'asset_id', 'source_center_id', 'destination_center_id', 'quantity', 'reason',
        'requested_by_user_id', 'requested_at', 'approved_by_user_id', 'approved_at',
        'dispatched_at', 'dispatch_evidence_path', 'received_by_user_id', 'received_at',
        'condition_at_dispatch', 'condition_at_receipt', 'status', 'remarks', 'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function asset(): BelongsTo { return $this->belongsTo(Asset::class); }
    public function sourceCenter(): BelongsTo { return $this->belongsTo(Center::class, 'source_center_id'); }
    public function destinationCenter(): BelongsTo { return $this->belongsTo(Center::class, 'destination_center_id'); }
}
