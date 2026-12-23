<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InspectionDocumentVerification extends Model {
    protected $fillable = ['inspection_id','inspection_document_type_id','inspection_batch_id','admission_id','status','auto_status','applicability_reason','applicability_scope','reference_number','issue_date','expiry_date','verified_by_user_id','verified_at','remarks_mr','reuse_path'];
    protected function casts(): array { return ['issue_date'=>'date','expiry_date'=>'date','verified_at'=>'datetime']; }
    public function type(): BelongsTo { return $this->belongsTo(InspectionDocumentType::class, 'inspection_document_type_id'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by_user_id'); }
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
    public function batch(): BelongsTo { return $this->belongsTo(InspectionBatch::class, 'inspection_batch_id'); }
}
