<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionParameter extends Model
{
    protected $fillable = [
        'inspection_template_version_id',
        'inspection_section_id',
        'code',
        'question_mr',
        'question_en',
        'description_mr',
        'description_en',
        'required_standard',
        'measurement_unit',
        'calculation_rule',
        'comparator',
        'required_measurement',
        'applicability_criteria',
        'mandatory_readiness',
        'master_version',
        'inspection_type',
        'requirement_level',
        'scope',
        'applicability_rule',
        'answer_type',
        'evidence_requirement',
        'required_quantity',
        'due_date_rule',
        'source_status',
        'source_document',
        'source_clause',
        'notification_number',
        'notification_date',
        'source_page',
        'source_url',
        'effective_date',
        'verification_status',
        'approved_relaxation',
        'enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'mandatory_readiness' => 'boolean',
            'notification_date' => 'date',
            'effective_date' => 'date',
            'required_measurement' => 'decimal:2',
        ];
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(InspectionSection::class, 'inspection_section_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id');
    }

    public function isMeasurable(): bool
    {
        return in_array($this->answer_type, ['quantity', 'measurement'], true);
    }
}
