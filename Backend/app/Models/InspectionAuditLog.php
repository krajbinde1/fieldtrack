<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InspectionAuditLog extends Model {
    protected $fillable = ['inspection_id','actor_user_id','action','context'];
    protected function casts(): array { return ['context'=>'array']; }
}
