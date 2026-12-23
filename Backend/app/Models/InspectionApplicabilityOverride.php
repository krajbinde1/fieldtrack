<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InspectionApplicabilityOverride extends Model {
    protected $fillable = ['inspection_id','inspection_answer_id','requested_status','reason','evidence_path','approval_status','requested_by_user_id','approved_by_user_id','approved_at'];
    protected function casts(): array { return ['approved_at'=>'datetime']; }
}
