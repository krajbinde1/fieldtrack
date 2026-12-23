<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InspectionBatch extends Model {
    protected $fillable = ['center_id','scheme_id','name','batch_number','trade_name','qp_code','start_date','scheduled_completion_date','batch_stage','has_ojt','requires_assessment','assessment_due_on','placement_due_on','post_placement_due_on','candidate_strength','is_active','approved_capacity','training_hours','residential_mix','scheme_version','ojt_start_date','ojt_end_date','assessment_scheduled_on','lifecycle_status'];
    protected function casts(): array { return ['start_date'=>'date','scheduled_completion_date'=>'date','assessment_due_on'=>'date','placement_due_on'=>'date','post_placement_due_on'=>'date','ojt_start_date'=>'date','ojt_end_date'=>'date','assessment_scheduled_on'=>'date','has_ojt'=>'boolean','requires_assessment'=>'boolean','is_active'=>'boolean']; }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
    public function scheme(): BelongsTo { return $this->belongsTo(Scheme::class); }
    public function candidates(): BelongsToMany { return $this->belongsToMany(Admission::class, 'inspection_batch_candidates')->withPivot(['is_residential','progress_stage','enrollment_status','status_reason','enrolled_at','exited_at'])->withTimestamps(); }
    public function trainers(): BelongsToMany { return $this->belongsToMany(Employee::class, 'inspection_batch_trainers')->withTimestamps(); }
    public function stageHistories(): HasMany { return $this->hasMany(BatchStageHistory::class); }
}
