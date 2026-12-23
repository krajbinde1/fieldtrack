<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InspectionSection extends Model {
    protected $fillable = ['inspection_template_version_id','code','name_mr','name_en','source_clause','default_scope','sort_order'];
    public function version(): BelongsTo { return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id'); }
    public function parameters(): HasMany { return $this->hasMany(InspectionParameter::class); }
}
