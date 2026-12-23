<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InspectionAnswer extends Model {
    protected $fillable = ['inspection_id','inspection_parameter_id','unit_key','inspection_batch_id','admission_id','status','auto_status','override_requested','override_reason','override_status','values','remarks_mr','observation_mr','corrective_action_mr','responsible_user_id','corrective_due_date'];
    protected function casts(): array { return ['override_requested'=>'boolean','values'=>'array','corrective_due_date'=>'date']; }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
    public function parameter(): BelongsTo { return $this->belongsTo(InspectionParameter::class, 'inspection_parameter_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
    public function evidence(): HasMany { return $this->hasMany(InspectionEvidence::class); }
}
