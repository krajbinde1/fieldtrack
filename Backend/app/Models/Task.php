<?php

namespace App\Models;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Services\Tasks\TaskAccessService;
use App\Services\Tasks\TaskStatusCalculator;
use App\Services\Tasks\TaskStepService;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    protected $fillable = [
        'reference_number',
        'center_id',
        'assignee_user_id',
        'assignee_employee_id',
        'assigned_by_user_id',
        'title',
        'description',
        'assigned_date',
        'assigned_at',
        'due_date',
        'priority',
        'status',
        'completed_at',
        'completion_remarks',
        'completed_by_user_id',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'assigned_date' => 'date',
            'assigned_at' => 'datetime',
            'due_date' => 'date',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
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

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TaskEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(TaskStep::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isOverdue(): bool
    {
        return TaskStatusCalculator::isOverdue($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function toApiArray(User $viewer, bool $detailed = false): array
    {
        $access = app(TaskAccessService::class);
        $steps = app(TaskStepService::class);
        $this->loadMissing(['center', 'assignee.employee', 'assignedBy.employee', 'completedBy.employee', 'cancelledBy', 'steps']);
        $progress = $steps->progress($this);

        $completed = $this->completed_at?->timezone(AttendanceCalendar::TIMEZONE);
        $assignedAt = $this->assigned_at?->timezone(AttendanceCalendar::TIMEZONE);
        $cancelled = $this->cancelled_at?->timezone(AttendanceCalendar::TIMEZONE);
        $bucket = TaskStatusCalculator::bucket($this);
        $assignee = $this->assignee;
        $assigner = $this->assignedBy;

        $payload = [
            'id' => $this->id,
            'reference_number' => $this->reference_number ?: ('TSK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT)),
            'title' => $this->title,
            'description' => $this->description,
            'center_id' => $this->center_id,
            'center_name' => $this->center?->name,
            'assignee_user_id' => $this->assignee_user_id,
            'assignee_name' => $assignee?->name,
            'assignee_role' => $assignee?->role,
            'assignee_role_label' => $assignee?->roleEnum()->label(),
            'assignee_designation' => $assignee ? $access->designation($assignee) : null,
            'assignee_photo_url' => $assignee ? app(\App\Services\ProfilePhotoService::class)->userUrl($assignee) : null,
            'assignee_initials' => $assignee ? $access->initials($assignee->name) : null,
            'assigned_by_user_id' => $this->assigned_by_user_id,
            'assigned_by_name' => $assigner?->name,
            'assigned_by_role' => $assigner?->role,
            'assigned_by_role_label' => $assigner?->roleEnum()->label(),
            'assigned_by_designation' => $assigner ? $access->designation($assigner) : null,
            'assigned_by_photo_url' => $assigner ? app(\App\Services\ProfilePhotoService::class)->userUrl($assigner) : null,
            'assigned_by_initials' => $assigner ? $access->initials($assigner->name) : null,
            'assigned_date' => $this->assigned_date?->toDateString(),
            'assigned_date_label' => $this->assigned_date?->format('d M Y'),
            'assigned_at' => $assignedAt?->toIso8601String(),
            'assigned_at_label' => TaskStatusCalculator::assignedAtLabel($assignedAt, $this->assigned_date),
            'due_date' => $this->due_date?->toDateString(),
            'due_date_label' => $this->due_date?->format('d M Y'),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'status' => $this->status?->value,
            'status_bucket' => $bucket,
            'status_label' => TaskStatusCalculator::label($this),
            'completed_at' => $completed?->toIso8601String(),
            'completed_at_label' => $completed?->format('d M Y, h:i A'),
            'completion_remarks' => $this->completion_remarks,
            'completed_by_name' => $this->completedBy?->name,
            'completed_late' => TaskStatusCalculator::completedLate($this),
            'completion_timing_label' => $this->status === TaskStatus::Completed
                ? (TaskStatusCalculator::completedLate($this) ? 'Completed Late' : 'Completed On Time')
                : null,
            'cancelled_at_label' => $cancelled?->format('d M Y, h:i A'),
            'cancellation_reason' => $this->cancellation_reason,
            'is_overdue' => $this->isOverdue(),
            'days_overdue' => TaskStatusCalculator::daysOverdue($this),
            'can_complete' => $access->canComplete($viewer, $this) && $this->status !== TaskStatus::Completed,
            'can_edit' => $access->canEdit($viewer, $this),
            'can_cancel' => $access->canCancel($viewer, $this),
            'can_manage_steps' => $steps->canManage($viewer, $this),
            'read_only' => ! $access->canComplete($viewer, $this) && ! $access->canEdit($viewer, $this),
            'has_steps' => $progress['has_steps'],
            'steps_total' => $progress['total'],
            'steps_completed' => $progress['completed'],
            'steps_in_progress' => $progress['in_progress'],
            'steps_pending' => $progress['pending'],
            'progress_percent' => $progress['percent'],
            'progress_label' => $progress['label'],
        ];

        if ($detailed) {
            $payload['events'] = $this->historyPayload();
            $payload['steps'] = $this->steps->map(fn (TaskStep $step): array => $step->toApiArray())->values()->all();
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyPayload(): array
    {
        $this->loadMissing(['events.actor', 'assignedBy', 'completedBy']);
        $events = $this->events;
        if ($events->isEmpty()) {
            $fallback = [[
                'event_type' => 'created',
                'label' => 'Task Created',
                'actor_name' => $this->assignedBy?->name,
                'created_at_label' => ($this->assigned_at ?? $this->created_at)?->timezone(AttendanceCalendar::TIMEZONE)?->format('d M Y, h:i A'),
            ]];
            if ($this->status === TaskStatus::Completed && $this->completed_at) {
                $fallback[] = [
                    'event_type' => 'completed',
                    'label' => 'Task Completed',
                    'actor_name' => $this->completedBy?->name ?: $this->assignee?->name,
                    'created_at_label' => $this->completed_at->timezone(AttendanceCalendar::TIMEZONE)->format('d M Y, h:i A'),
                ];
            }

            return $fallback;
        }

        return $events->map(function (TaskEvent $event): array {
            $when = $event->created_at?->timezone(AttendanceCalendar::TIMEZONE);

            return [
                'event_type' => $event->event_type,
                'label' => match ($event->event_type) {
                    'created' => 'Task Created',
                    'updated' => 'Task Updated',
                    'due_date_changed' => 'Due Date Changed',
                    'priority_changed' => 'Priority Changed',
                    'completed' => 'Task Completed',
                    'cancelled' => 'Task Cancelled',
                    'reopened' => 'Task Reopened',
                    'step_created' => 'Step Added',
                    'step_updated' => 'Step Updated',
                    'step_status_changed' => 'Step Status Changed',
                    'step_completed' => 'Step Completed',
                    'step_reopened' => 'Step Reopened',
                    'step_deleted' => 'Step Deleted',
                    'step_reordered' => 'Steps Reordered',
                    default => ucfirst(str_replace('_', ' ', $event->event_type)),
                },
                'actor_name' => $event->actor?->name,
                'payload' => $event->payload,
                'created_at_label' => $when?->format('d M Y, h:i A'),
            ];
        })->all();
    }
}
