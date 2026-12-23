<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InspectionTemplateVersion extends Model {
    protected $fillable = ['inspection_template_id','version','status','effective_from','snapshot'];
    protected function casts(): array { return ['effective_from'=>'datetime','snapshot'=>'array']; }
    public function template(): BelongsTo { return $this->belongsTo(InspectionTemplate::class, 'inspection_template_id'); }
    public function sections(): HasMany { return $this->hasMany(InspectionSection::class); }
    public function parameters(): HasMany { return $this->hasMany(InspectionParameter::class); }
}
