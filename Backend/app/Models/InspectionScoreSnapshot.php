<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InspectionScoreSnapshot extends Model {
    protected $fillable = ['inspection_id','score_scope','inspection_batch_id','stage_code','applicable_count','compliant_count','non_compliant_count','not_applicable_count','not_yet_due_count','not_verified_count','inactive_count','compliance_percentage','scorable','calculation','payload','captured_at'];
    protected function casts(): array { return ['scorable'=>'boolean','calculation'=>'array','payload'=>'array','captured_at'=>'datetime']; }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
}
