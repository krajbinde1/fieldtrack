<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentDocumentVerification extends Model
{
    protected $fillable = [
        'admission_id', 'admission_document_id', 'document_type', 'status',
        'verified_by_user_id', 'verified_at', 'remarks',
    ];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }
}
