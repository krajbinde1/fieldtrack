<?php

namespace App\Services\Tasks;

use App\Enums\TaskStatus;
use App\Enums\TaskStepStatus;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\TaskStep;
use App\Models\User;
use App\Support\AttendanceCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskStepService
{
    public function __construct(
        private readonly TaskAccessService $access,
    ) {}

    public function canManage(User $user, Task $task): bool
    {
        return (int) $task->assignee_user_id === (int) $user->id
            && $task->status === TaskStatus::Pending;
    }

    /**
     * @return array{total: int, completed: int, in_progress: int, pending: int, percent: int, label: string, has_steps: bool}
     */
    public function progress(Task $task): array
    {
        $steps = $task->relationLoaded('steps')
            ? $task->steps
            : $task->steps()->orderBy('sort_order')->orderBy('id')->get();

        $total = $steps->count();
        $completed = $steps->filter(fn (TaskStep $step): bool => $step->status === TaskStepStatus::Completed)->count();
        $inProgress = $steps->filter(fn (TaskStep $step): bool => $step->status === TaskStepStatus::InProgress)->count();
        $pending = $total - $completed - $inProgress;
        $percent = $total === 0 ? 0 : (int) round(($completed / $total) * 100);

        return [
            'total' => $total,
            'completed' => $completed,
            'in_progress' => $inProgress,
            'pending' => $pending,
            'percent' => $percent,
            'label' => $total === 0 ? '' : $completed.'/'.$total.' Steps Completed — '.$percent.'%',
            'has_steps' => $total > 0,
        ];
    }

    public function assertParentCompletable(Task $task): void
    {
        $progress = $this->progress($task->loadMissing('steps'));
        if ($progress['has_steps'] && $progress['completed'] < $progress['total']) {
            throw ValidationException::withMessages([
                'status' => 'Complete every task step before marking this task as completed.',
            ]);
        }
    }

    public function add(User $actor, Task $task, array $input): Task
    {
        $this->assertCanManage($actor, $task);
        $title = trim((string) ($input['title'] ?? ''));
        $this->assertTitle($title);

        $duplicate = TaskStep::query()
            ->where('task_id', $task->id)
            ->where('title', $title)
            ->where('created_by_user_id', $actor->id)
            ->where('created_at', '>=', now()->subSeconds(20))
            ->first();
        if ($duplicate instanceof TaskStep) {
            return $this->reload($task);
        }

        DB::transaction(function () use ($actor, $task, $title): void {
            $order = (int) TaskStep::query()->where('task_id', $task->id)->max('sort_order') + 1;
            $step = TaskStep::query()->create([
                'task_id' => $task->id,
                'title' => $title,
                'status' => TaskStepStatus::Pending,
                'sort_order' => $order,
                'created_by_user_id' => $actor->id,
                'updated_by_user_id' => $actor->id,
            ]);
            $this->record($task, $actor, 'step_created', [
                'step_id' => $step->id,
                'title' => $step->title,
            ]);
        });

        return $this->reload($task);
    }

    public function update(User $actor, Task $task, TaskStep $step, array $input): Task
    {
        $this->assertCanManage($actor, $task);
        $this->assertOwns($task, $step);

        $title = array_key_exists('title', $input) ? trim((string) $input['title']) : $step->title;
        $this->assertTitle($title);
        $status = array_key_exists('status', $input)
            ? TaskStepStatus::tryFrom((string) $input['status'])
            : $step->status;
        if (! $status instanceof TaskStepStatus) {
            throw ValidationException::withMessages(['status' => 'Choose Pending, In Progress, or Completed.']);
        }

        $changes = [];
        if ($title !== $step->title) {
            $changes['step_updated'] = ['step_id' => $step->id, 'from' => $step->title, 'to' => $title];
        }
        if ($status !== $step->status) {
            $changes[$status === TaskStepStatus::Completed ? 'step_completed' : ($step->status === TaskStepStatus::Completed ? 'step_reopened' : 'step_status_changed')] = [
                'step_id' => $step->id,
                'title' => $title,
                'from' => $step->status?->value,
                'to' => $status->value,
            ];
        }

        $payload = [
            'title' => $title,
            'status' => $status,
            'updated_by_user_id' => $actor->id,
        ];
        if ($status === TaskStepStatus::Completed) {
            $payload['completed_at'] = $step->completed_at ?? AttendanceCalendar::now();
            $payload['completed_by_user_id'] = $step->completed_by_user_id ?? $actor->id;
        } else {
            $payload['completed_at'] = null;
            $payload['completed_by_user_id'] = null;
        }

        $step->forceFill($payload)->save();
        foreach ($changes as $type => $eventPayload) {
            $this->record($task, $actor, $type, $eventPayload);
        }

        return $this->reload($task);
    }

    public function delete(User $actor, Task $task, TaskStep $step): Task
    {
        $this->assertCanManage($actor, $task);
        $this->assertOwns($task, $step);
        if ($step->status === TaskStepStatus::Completed) {
            throw ValidationException::withMessages([
                'status' => 'Reopen a completed step before deleting it.',
            ]);
        }

        $step->delete();
        $this->record($task, $actor, 'step_deleted', [
            'step_id' => $step->id,
            'title' => $step->title,
        ]);

        return $this->reload($task);
    }

    /**
     * @param  list<int>  $stepIds
     */
    public function reorder(User $actor, Task $task, array $stepIds): Task
    {
        $this->assertCanManage($actor, $task);
        $existing = TaskStep::query()->where('task_id', $task->id)->orderBy('sort_order')->orderBy('id')->pluck('id')->all();
        $incoming = array_values(array_unique(array_map('intval', $stepIds)));
        sort($existing);
        $sortedIncoming = $incoming;
        sort($sortedIncoming);
        if ($existing !== $sortedIncoming) {
            throw ValidationException::withMessages(['steps' => 'Reorder the current task steps only.']);
        }

        DB::transaction(function () use ($actor, $task, $incoming): void {
            foreach ($incoming as $index => $stepId) {
                TaskStep::query()->where('task_id', $task->id)->whereKey($stepId)->update([
                    'sort_order' => $index + 1,
                    'updated_by_user_id' => $actor->id,
                ]);
            }
            $this->record($task, $actor, 'step_reordered', ['step_ids' => $incoming]);
        });

        return $this->reload($task);
    }

    private function assertCanManage(User $actor, Task $task): void
    {
        abort_unless($this->access->canView($actor, $task), 403);
        abort_unless($this->canManage($actor, $task), 403);
    }

    private function assertOwns(Task $task, TaskStep $step): void
    {
        abort_unless((int) $step->task_id === (int) $task->id, 404);
    }

    private function assertTitle(string $title): void
    {
        $errors = [];
        if ($title === '') {
            $errors['title'] = 'Enter a step name.';
        }
        if (mb_strlen($title) > 255) {
            $errors['title'] = 'The step name may not be greater than 255 characters.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function reload(Task $task): Task
    {
        return $task->fresh(['center', 'assignee.employee', 'assignedBy.employee', 'completedBy.employee', 'events.actor', 'steps.completedBy', 'steps.createdBy', 'steps.updatedBy']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function record(Task $task, User $actor, string $type, array $payload = []): void
    {
        TaskEvent::query()->create([
            'task_id' => $task->id,
            'actor_user_id' => $actor->id,
            'event_type' => $type,
            'payload' => $payload === [] ? null : $payload,
            'created_at' => AttendanceCalendar::now(),
        ]);
    }
}
