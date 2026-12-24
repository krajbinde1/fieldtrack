<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class InspectionEvidence extends Model {
    protected $table = 'inspection_evidence';
    protected $fillable = ['inspection_id','inspection_answer_id','disk','path','original_name','mime_type','size_bytes','kind','uploaded_by_user_id','latitude','longitude','location_accuracy','captured_at','client_upload_id','center_id','question_code'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_accuracy' => 'decimal:2',
            'captured_at' => 'datetime',
        ];
    }

    public function inspection(): BelongsTo { return $this->belongsTo(Inspection::class); }

    public function answer(): BelongsTo { return $this->belongsTo(InspectionAnswer::class, 'inspection_answer_id'); }
}
