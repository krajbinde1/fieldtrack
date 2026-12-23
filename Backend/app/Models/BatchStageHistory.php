<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class BatchStageHistory extends Model {
    protected $fillable = ['inspection_batch_id','from_stage','to_stage','changed_at','changed_by_user_id','reason','skipped'];
    protected function casts(): array { return ['changed_at'=>'datetime','skipped'=>'boolean']; }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
}
