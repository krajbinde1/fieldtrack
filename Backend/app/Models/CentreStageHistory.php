<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class CentreStageHistory extends Model {
    protected $fillable = ['center_id','from_stage','to_stage','changed_at','changed_by_user_id','reason'];
    protected function casts(): array { return ['changed_at'=>'datetime']; }
    public function center(): BelongsTo { return $this->belongsTo(Center::class); }
}
