<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inspection extends Model
{
    protected $fillable = [
        'reference_number',
        'checklist_code',
        'inspection_type',
        'inspection_template_version_id',
        'center_id',
        'scheme_id',
        'inspector_user_id',
        'inspector_designation',
        'scope',
        'status',
        'idempotency_key',
        'basic_details',
        'selected_batch_ids',
        'latitude',
        'longitude',
        'started_at',
        'submitted_at',
        'previous_inspection_id',
        'qa_verified_by_user_id',
        'qa_verified_at',
        'coordinator_reviewed_by_user_id',
        'coordinator_reviewed_at',
        'finalized_by_user_id',
        'finalized_at',
        'return_reason',
        'qa_reverification_required',
        'internal_readiness_status',
        'qa_certification_status',
    ];

    protected function casts(): array
    {
        return [
            'basic_details' => 'array',
            'selected_batch_ids' => 'array',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'qa_verified_at' => 'datetime',
            'coordinator_reviewed_at' => 'datetime',
            'finalized_at' => 'datetime',
            'qa_reverification_required' => 'boolean',
        ];
    }

    public function isFinalized(): bool
    {
        return in_array($this->status, ['submitted', 'finalized'], true);
    }

    public function isOpenForInspection(): bool
    {
        return in_array($this->status, ['draft', 'verification_pending', 'returned_for_correction'], true);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(Scheme::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_user_id');
    }

    public function qaVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'qa_verified_by_user_id');
    }

    public function coordinatorReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coordinator_reviewed_by_user_id');
    }

    public function finalizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by_user_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplateVersion::class, 'inspection_template_version_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(InspectionAnswer::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(InspectionScoreSnapshot::class);
    }

    public function correctiveActions(): HasMany
    {
        return $this->hasMany(InspectionCorrectiveAction::class);
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(InspectionEvidence::class);
    }

    public function documentVerifications(): HasMany
    {
        return $this->hasMany(InspectionDocumentVerification::class);
    }

    public function correctionAudits(): HasMany
    {
        return $this->hasMany(InspectionCorrectionAudit::class);
    }
}
