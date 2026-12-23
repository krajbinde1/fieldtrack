from pathlib import Path

ROOT = Path(__file__).resolve().parents[1] / "app" / "Models"

MODELS = {
    "InspectionTemplate": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class InspectionTemplate extends Model {
    protected $fillable = ['code','name','full_name','scoring_mode','master_data_ready'];
    protected function casts(): array { return ['master_data_ready'=>'boolean']; }
    public function versions(): HasMany { return $this->hasMany(InspectionTemplateVersion::class); }
}
''',
    "InspectionTemplateVersion": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class InspectionTemplateVersion extends Model {
    protected $fillable = ['inspection_template_id','version','status','effective_from','snapshot'];
    protected function casts(): array { return ['effective_from'=>'datetime','snapshot'=>'array']; }
    public function template(): BelongsTo { return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id'); }
    public function sections(): HasMany { return $this->hasMany(InspectionSection::class); }
    public function parameters(): HasMany { return $this->hasMany(InspectionParameter::class); }
}
''',
    "InspectionSection": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class InspectionSection extends Model {
    protected $fillable = ['inspection_template_version_id','code','name_mr','name_en','source_clause','default_scope','sort_order'];
    public function version(): BelongsTo { return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id'); }
    public function parameters(): HasMany { return $this->hasMany(InspectionParameter::class); }
}
''',
    "InspectionParameter": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class InspectionParameter extends Model {
    protected $fillable = ['inspection_template_version_id','inspection_section_id','code','question_mr','question_en','scope','applicability_rule','answer_type','evidence_requirement','required_quantity','due_date_rule','source_status','source_document','source_clause','notification_number','notification_date','source_page','source_url','effective_date','verification_status','approved_relaxation','enabled','sort_order'];
    protected function casts(): array { return ['enabled'=>'boolean','notification_date'=>'date','effective_date'=>'date']; }
    public function section(): BelongsTo { return $this->belongsTo(InspectionSection::class, 'inspection_section_id'); }
    public function version(): BelongsTo { return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id'); }
}
''',
    "InspectionDocumentType": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
class InspectionDocumentType extends Model {
    protected $fillable = ['code','name_mr','name_en','label_mr','label_en','sf_reference','source_status','sort_order'];
}
''',
    "InspectionBatch": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class InspectionBatch extends Model {
    protected $fillable = ['center_id','scheme_id','name','batch_number','trade_name','qp_code','start_date','scheduled_completion_date','batch_stage','has_ojt','requires_assessment','assessment_due_on','placement_due_on','post_placement_due_on','candidate_strength','is_active'];
    protected function casts(): array { return ['start_date'=>'date','scheduled_completion_date'=>'date','assessment_due_on'=>'date','placement_due_on'=>'date','post_placement_due_on'=>'date','has_ojt'=>'boolean','requires_assessment'=>'boolean','is_active'=>'boolean']; }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
    public function scheme(): BelongsTo { return $this->belongsTo(Scheme::class); }
    public function candidates(): BelongsToMany { return $this->belongsToMany(Admission::class, 'inspection_batch_candidates')->withPivot(['is_residential','progress_stage'])->withTimestamps(); }
    public function stageHistories(): HasMany { return $this->hasMany(BatchStageHistory::class); }
}
''',
    "CentreStageHistory": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class CentreStageHistory extends Model {
    protected $fillable = ['center_id','from_stage','to_stage','changed_at','changed_by_user_id','reason'];
    protected function casts(): array { return ['changed_at'=>'datetime']; }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
}
''',
    "BatchStageHistory": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class BatchStageHistory extends Model {
    protected $fillable = ['inspection_batch_id','from_stage','to_stage','changed_at','changed_by_user_id','reason','skipped'];
    protected function casts(): array { return ['changed_at'=>'datetime','skipped'=>'boolean']; }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
}
''',
    "Inspection": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class Inspection extends Model {
    protected $fillable = ['reference_number','checklist_code','inspection_template_version_id','center_id','scheme_id','inspector_user_id','inspector_designation','scope','status','idempotency_key','basic_details','selected_batch_ids','latitude','longitude','started_at','submitted_at','previous_inspection_id'];
    protected function casts(): array { return ['basic_details'=>'array','selected_batch_ids'=>'array','started_at'=>'datetime','submitted_at'=>'datetime']; }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
    public function scheme(): BelongsTo { return $this->belongsTo(Scheme::class); }
    public function inspector(): BelongsTo { return $this->belongsTo(User::class, 'inspector_user_id'); }
    public function version(): BelongsTo { return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id'); }
    public function answers(): HasMany { return $this->hasMany(InspectionAnswer::class); }
    public function scores(): HasMany { return $this->hasMany(InspectionScoreSnapshot::class); }
    public function correctiveActions(): HasMany { return $this->hasMany(InspectionCorrectiveAction::class); }
    public function evidence(): HasMany { return $this->hasMany(InspectionEvidence::class); }
}
''',
    "InspectionAnswer": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
class InspectionAnswer extends Model {
    protected $fillable = ['inspection_id','inspection_parameter_id','unit_key','inspection_batch_id','admission_id','status','auto_status','override_requested','override_reason','override_status','values','remarks_mr','observation_mr','corrective_action_mr','responsible_user_id','corrective_due_date'];
    protected function casts(): array { return ['override_requested'=>'boolean','values'=>'array','corrective_due_date'=>'date']; }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
    public function parameter(): BelongsTo { return $this->belongsTo(InspectionParameter::class, 'inspection_parameter_id'); }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
    public function evidence(): HasMany { return $this->hasMany(InspectionEvidence::class); }
}
''',
    "InspectionEvidence": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class InspectionEvidence extends Model {
    protected $table = 'inspection_evidence';
    protected $fillable = ['inspection_id','inspection_answer_id','disk','path','original_name','mime_type','size_bytes','kind','uploaded_by_user_id'];
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
}
''',
    "InspectionScoreSnapshot": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class InspectionScoreSnapshot extends Model {
    protected $fillable = ['inspection_id','score_scope','inspection_batch_id','stage_code','applicable_count','compliant_count','non_compliant_count','not_applicable_count','not_yet_due_count','not_verified_count','inactive_count','compliance_percentage','scorable','calculation','payload','captured_at'];
    protected function casts(): array { return ['scorable'=>'boolean','calculation'=>'array','payload'=>'array','captured_at'=>'datetime']; }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
}
''',
    "InspectionCorrectiveAction": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class InspectionCorrectiveAction extends Model {
    protected $fillable = ['inspection_id','inspection_answer_id','task_id','center_id','inspection_batch_id','status','observation_mr','corrective_action_mr','assigned_by_user_id','assigned_to_user_id','due_date','completed_at','reviewed_at','reviewed_by_user_id','rectification_remarks_mr','source_reference','idempotency_key'];
    protected function casts(): array { return ['due_date'=>'date','completed_at'=>'datetime','reviewed_at'=>'datetime']; }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
    public function task(): BelongsTo { return $this->belongsTo(Task::class); }
    public function answer(): BelongsTo { return $this->belongsTo(InspectionAnswer::class, 'inspection_answer_id'); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to_user_id'); }
}
''',
    "InspectionAuditLog": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
class InspectionAuditLog extends Model {
    protected $fillable = ['inspection_id','actor_user_id','action','context'];
    protected function casts(): array { return ['context'=>'array']; }
}
''',
    "InspectionDocumentVerification": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
class InspectionDocumentVerification extends Model {
    protected $fillable = ['inspection_id','inspection_document_type_id','inspection_batch_id','admission_id','status','reference_number','issue_date','expiry_date','verified_by_user_id','verified_at','remarks_mr','reuse_path'];
    protected function casts(): array { return ['issue_date'=>'date','expiry_date'=>'date','verified_at'=>'datetime']; }
    public function type(): BelongsTo { return $this->belongsTo(InspectionDocumentType::class, 'inspection_document_type_id'); }
}
''',
    "InspectionApplicabilityOverride": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
class InspectionApplicabilityOverride extends Model {
    protected $fillable = ['inspection_id','inspection_answer_id','requested_status','reason','evidence_path','approval_status','requested_by_user_id','approved_by_user_id','approved_at'];
    protected function casts(): array { return ['approved_at'=>'datetime']; }
}
''',
    "InspectionReverificationHistory": '''<?php
namespace App\\Models;
use Illuminate\\Database\\Eloquent\\Model;
class InspectionReverificationHistory extends Model {
    protected $fillable = ['original_inspection_id','reverification_inspection_id','inspection_corrective_action_id','reviewed_by_user_id','result','remarks_mr'];
}
''',
}

for name, body in MODELS.items():
    (ROOT / f"{name}.php").write_text(body, encoding="utf-8")
print(f"wrote {len(MODELS)} models")
