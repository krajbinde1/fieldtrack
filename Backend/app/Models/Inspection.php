<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    public function documentVerifications(): HasMany { return $this->hasMany(InspectionDocumentVerification::class); }
}
