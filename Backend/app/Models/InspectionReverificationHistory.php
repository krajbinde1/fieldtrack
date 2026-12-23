<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InspectionReverificationHistory extends Model {
    protected $fillable = ['original_inspection_id','reverification_inspection_id','inspection_corrective_action_id','reviewed_by_user_id','result','remarks_mr'];
}
