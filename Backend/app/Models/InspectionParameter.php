<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InspectionParameter extends Model {
    protected $fillable = ['inspection_template_version_id','inspection_section_id','code','question_mr','question_en','scope','applicability_rule','answer_type','evidence_requirement','required_quantity','due_date_rule','source_status','source_document','source_clause','notification_number','notification_date','source_page','source_url','effective_date','verification_status','approved_relaxation','enabled','sort_order'];
    protected function casts(): array { return ['enabled'=>'boolean','notification_date'=>'date','effective_date'=>'date']; }
    public function section(): BelongsTo { return $this->belongsTo(InspectionSection::class, 'inspection_section_id'); }
    public function version(): BelongsTo { return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id'); }
}
