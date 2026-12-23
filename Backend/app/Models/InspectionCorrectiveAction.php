<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionCorrectiveAction extends Model
{
    protected $fillable = [
        'inspection_id',
        'inspection_answer_id',
        'task_id',
        'center_id',
        'inspection_batch_id',
        'status',
        'observation_mr',
        'corrective_action_mr',
        'assigned_by_user_id',
        'assigned_to_user_id',
        'due_date',
        'completed_at',
        'reviewed_at',
        'reviewed_by_user_id',
        'rectification_remarks_mr',
        'source_reference',
        'idempotency_key',
        'inspection_type',
        'parameter_code',
        'required_standard',
        'actual_quantity',
        'shortfall',
        'rectification_evidence_path',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'completed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'actual_quantity' => 'decimal:2',
            'shortfall' => 'decimal:2',
        ];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function answer(): BelongsTo
    {
        return $this->belongsTo(InspectionAnswer::class, 'inspection_answer_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }
}
