<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentEntitlementRequirement extends Model
{
    protected $fillable = ['scheme_id', 'student_entitlement_type_id', 'required_quantity', 'due_on', 'source_reference'];

    protected function casts(): array
    {
        return ['due_on' => 'date'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(StudentEntitlementType::class, 'student_entitlement_type_id');
    }
}
