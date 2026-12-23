<?php

namespace App\Services\Tasks;

use App\Enums\TaskStatus;
use App\Models\Task;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class TaskStatusCalculator
{
    public static function today(): string
    {
        return AttendanceCalendar::today()->toDateString();
    }

    public static function bucket(Task $task): string
    {
        if ($task->status === TaskStatus::Cancelled) {
            return 'cancelled';
        }
        if ($task->status === TaskStatus::Completed) {
            return 'completed';
        }
        if (self::isOverdue($task)) {
            return 'overdue';
        }

        return 'pending';
    }

    public static function isOverdue(Task $task): bool
    {
        return $task->status === TaskStatus::Pending
            && $task->due_date !== null
            && $task->due_date->toDateString() < self::today();
    }

    public static function daysOverdue(Task $task): int
    {
        if (! self::isOverdue($task) || $task->due_date === null) {
            return 0;
        }

        return (int) $task->due_date->copy()->startOfDay()->diffInDays(AttendanceCalendar::today());
    }

    public static function completedLate(Task $task): bool
    {
        if ($task->status !== TaskStatus::Completed || $task->due_date === null || $task->completed_at === null) {
            return false;
        }

        $completedOn = $task->completed_at->copy()->timezone(AttendanceCalendar::TIMEZONE)->toDateString();

        return $completedOn > $task->due_date->toDateString();
    }

    public static function label(Task $task): string
    {
        return match (self::bucket($task)) {
            'overdue' => 'Overdue',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            default => 'Pending',
        };
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public static function applyStatusFilter(Builder $query, string $filter): Builder
    {
        $today = self::today();

        return match ($filter) {
            'pending' => $query->where('status', TaskStatus::Pending->value)->whereDate('due_date', '>=', $today),
            'overdue' => $query->where('status', TaskStatus::Pending->value)->whereDate('due_date', '<', $today),
            'completed' => $query->where('status', TaskStatus::Completed->value),
            'cancelled' => $query->where('status', TaskStatus::Cancelled->value),
            default => $query->where('status', '!=', TaskStatus::Cancelled->value),
        };
    }

    /**
     * @param  Builder<Task>  $query
     * @return array{total: int, pending: int, completed: int, overdue: int}
     */
    public static function counts(Builder $query): array
    {
        $today = self::today();
        $base = (clone $query)->where('status', '!=', TaskStatus::Cancelled->value);

        $completed = (clone $base)->where('status', TaskStatus::Completed->value)->count();
        $overdue = (clone $base)->where('status', TaskStatus::Pending->value)->whereDate('due_date', '<', $today)->count();
        $pending = (clone $base)->where('status', TaskStatus::Pending->value)->whereDate('due_date', '>=', $today)->count();

        return [
            'total' => $pending + $overdue + $completed,
            'pending' => $pending,
            'completed' => $completed,
            'overdue' => $overdue,
        ];
    }

    public static function assignedAtLabel(?Carbon $assignedAt, mixed $assignedDate): string
    {
        if ($assignedAt !== null) {
            return $assignedAt->copy()->timezone(AttendanceCalendar::TIMEZONE)->format('d M Y, h:i A');
        }
        if ($assignedDate instanceof Carbon) {
            return $assignedDate->format('d M Y');
        }

        return '';
    }
}
