<?php

namespace App\Models;

use App\Enums\TaskStepStatus;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaskStep extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'task_id',
        'title',
        'status',
        'sort_order',
        'created_by_user_id',
        'updated_by_user_id',
        'completed_by_user_id',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => TaskStepStatus::class,
            'completed_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        $this->loadMissing(['completedBy', 'createdBy', 'updatedBy']);
        $completed = $this->completed_at?->timezone(AttendanceCalendar::TIMEZONE);
        $created = $this->created_at?->timezone(AttendanceCalendar::TIMEZONE);
        $updated = $this->updated_at?->timezone(AttendanceCalendar::TIMEZONE);

        return [
            'id' => $this->id,
            'task_id' => $this->task_id,
            'title' => $this->title,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'sort_order' => $this->sort_order,
            'completed' => $this->status === TaskStepStatus::Completed,
            'completed_at' => $completed?->toIso8601String(),
            'completed_at_label' => $completed?->format('d M Y, h:i A'),
            'completed_by_name' => $this->completedBy?->name,
            'created_by_name' => $this->createdBy?->name,
            'updated_by_name' => $this->updatedBy?->name,
            'created_at_label' => $created?->format('d M Y, h:i A'),
            'updated_at_label' => $updated?->format('d M Y, h:i A'),
        ];
    }
}
