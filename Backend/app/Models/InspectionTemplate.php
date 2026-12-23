<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InspectionTemplate extends Model {
    protected $fillable = ['code','name','full_name','scoring_mode','master_data_ready'];
    protected function casts(): array { return ['master_data_ready'=>'boolean']; }
    public function versions(): HasMany { return $this->hasMany(InspectionTemplateVersion::class); }
}
