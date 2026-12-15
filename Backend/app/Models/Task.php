<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $fillable = [
        'center_id',
        'assignee_user_id',
        'assignee_employee_id',
        'assigned_by_user_id',
        'title',
        'description',
        'assigned_date',
        'due_date',
        'priority',
        'status',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_date' => 'date',
            'due_date' => 'date',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    public function assigneeEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assignee_employee_id');
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === TaskStatus::Pending
            && $this->due_date !== null
            && $this->due_date->toDateString() < AttendanceCalendar::today()->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(User $viewer): array
    {
        $completed = $this->completed_at?->timezone(AttendanceCalendar::TIMEZONE);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'center_id' => $this->center_id,
            'center_name' => $this->center?->name,
            'assignee_user_id' => $this->assignee_user_id,
            'assignee_name' => $this->assignee?->name,
            'assigned_by_user_id' => $this->assigned_by_user_id,
            'assigned_by_name' => $this->assignedBy?->name,
            'assigned_date' => $this->assigned_date?->toDateString(),
            'assigned_date_label' => $this->assigned_date?->format('d M Y'),
            'due_date' => $this->due_date?->toDateString(),
            'due_date_label' => $this->due_date?->format('d M Y'),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->isOverdue() ? 'Overdue' : $this->status?->label(),
            'completed_at' => $completed?->toIso8601String(),
            'completed_at_label' => $completed?->format('d M Y, h:i A'),
            'is_overdue' => $this->isOverdue(),
            'can_complete' => (int) $this->assignee_user_id === (int) $viewer->id,
        ];
    }
}
