<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InspectionEvidence extends Model {
    protected $table = 'inspection_evidence';
    protected $fillable = ['inspection_id','inspection_answer_id','disk','path','original_name','mime_type','size_bytes','kind','uploaded_by_user_id'];
    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }
}
