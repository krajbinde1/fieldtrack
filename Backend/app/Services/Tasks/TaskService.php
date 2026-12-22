<?php

namespace App\Services\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\UserRole;
use App\Models\Center;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifications\WalletNotifier;
use App\Services\OrganizationAccessService;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly WalletNotifier $notifier,
    ) {}

    public function canAssign(User $user): bool
    {
        return $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager();
    }

    public function canViewOwn(User $user): bool
    {
        return $this->canAssign($user) || $user->isEmployeeUser();
    }

    /**
     * @return Collection<int, Center>
     */
    public function centersFor(User $user): Collection
    {
        abort_unless($this->canAssign($user), 403);

        return $this->access->centerQuery($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * @return Collection<int, User>
     */
    public function assigneesFor(User $user, int $centerId): Collection
    {
        $center = $this->authorizedCenter($user, $centerId);

        if ($user->isCenterManager()) {
            return $this->employeesForCenter($center)
                ->map(fn (Employee $employee): User => $employee->user)
                ->filter(fn (?User $account): bool => $account instanceof User)
                ->values();
        }

        if ($user->isProjectHead()) {
            return $this->managersForCenter($center)
                ->merge($this->coordinatorsForCenter($center))
                ->unique('id')
                ->values();
        }

        return $this->managersForCenter($center);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function assign(User $actor, array $input): Task
    {
        abort_unless($this->canAssign($actor), 403);

        $center = $this->authorizedCenter($actor, (int) ($input['center_id'] ?? 0));
        $assignee = $this->authorizedAssignee($actor, $center, (int) ($input['assignee_user_id'] ?? 0));
        if ($center->is_play_review && ! $assignee->is_play_review) {
            throw ValidationException::withMessages([
                'assignee_user_id' => 'Play review accounts can only assign tasks inside the demo center.',
            ]);
        }
        $priority = TaskPriority::tryFrom((string) ($input['priority'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $dueDate = (string) ($input['due_date'] ?? '');

        $errors = [];
        if ($title === '') {
            $errors['title'] = 'Enter a task title.';
        }
        if (mb_strlen($title) > 160) {
            $errors['title'] = 'The task title may not be greater than 160 characters.';
        }
        if (mb_strlen($description) > 2000) {
            $errors['description'] = 'The description may not be greater than 2000 characters.';
        }
        if ($dueDate === '' || strtotime($dueDate) === false) {
            $errors['due_date'] = 'Choose a due date.';
        }
        if (! $priority instanceof TaskPriority) {
            $errors['priority'] = 'Choose Normal or High priority.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $task = DB::transaction(function () use ($actor, $center, $assignee, $title, $description, $dueDate, $priority): Task {
            return Task::query()->create([
                'center_id' => $center->id,
                'assignee_user_id' => $assignee->id,
                'assignee_employee_id' => $assignee->employee_id,
                'assigned_by_user_id' => $actor->id,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'assigned_date' => AttendanceCalendar::today()->toDateString(),
                'due_date' => date('Y-m-d', strtotime($dueDate)),
                'priority' => $priority,
                'status' => TaskStatus::Pending,
            ]);
        });

        $task->load(['center', 'assignee', 'assignedBy']);
        $this->notifier->notify(
            $assignee,
            'task_assigned',
            'task-assigned:'.$task->id,
            'New task assigned',
            $actor->name.' assigned "'.$task->title.'" to you. Due '.$task->due_date?->format('d M Y').'.',
            '/tasks',
            [
                'task_id' => (string) $task->id,
                'web_route' => '/admin/my-tasks',
            ],
        );

        return $task;
    }

    public function complete(User $actor, Task $task): Task
    {
        abort_unless((int) $task->assignee_user_id === (int) $actor->id, 403);
        if ($task->status === TaskStatus::Completed) {
            return $task->load(['center', 'assignee', 'assignedBy']);
        }

        $task->forceFill([
            'status' => TaskStatus::Completed,
            'completed_at' => AttendanceCalendar::now(),
        ])->save();
        $task->load(['center', 'assignee', 'assignedBy']);

        $creator = $task->assignedBy;
        if ($creator instanceof User && ! $creator->is($actor)) {
            $when = $task->completed_at?->timezone(AttendanceCalendar::TIMEZONE)->format('d M Y, h:i A');
            $this->notifier->notify(
                $creator,
                'task_completed',
                'task-completed:'.$task->id.':'.$task->completed_at?->timestamp,
                'Task completed',
                $actor->name.' completed "'.$task->title.'" on '.$when.'.',
                '/tasks/assigned',
                [
                    'task_id' => (string) $task->id,
                    'web_route' => '/admin/assigned-tasks',
                ],
            );
        }

        return $task;
    }

    public function reopen(User $actor, Task $task): Task
    {
        abort_unless((int) $task->assignee_user_id === (int) $actor->id, 403);
        if ($task->status === TaskStatus::Pending) {
            return $task->load(['center', 'assignee', 'assignedBy']);
        }

        $task->forceFill([
            'status' => TaskStatus::Pending,
            'completed_at' => null,
        ])->save();

        return $task->load(['center', 'assignee', 'assignedBy']);
    }

    /**
     * @return Collection<int, Task>
     */
    public function myTasks(User $user, string $filter): Collection
    {
        abort_unless($this->canViewOwn($user), 403);

        return $this->applyFilter(
            Task::query()->where('assignee_user_id', $user->id),
            $filter,
        )->get();
    }

    /**
     * @return Collection<int, Task>
     */
    public function assignedTasks(User $user, string $filter): Collection
    {
        abort_unless($this->canAssign($user), 403);

        return $this->applyFilter(
            Task::query()->where('assigned_by_user_id', $user->id),
            $filter,
        )->get();
    }

    /**
     * @return Builder<Task>
     */
    private function applyFilter(Builder $query, string $filter): Builder
    {
        $today = AttendanceCalendar::today()->toDateString();
        $query->with(['center:id,name', 'assignee:id,name', 'assignedBy:id,name']);

        if ($filter === 'pending') {
            $query->where('status', TaskStatus::Pending->value);
        } elseif ($filter === 'completed') {
            $query->where('status', TaskStatus::Completed->value);
        } elseif ($filter === 'overdue') {
            $query->where('status', TaskStatus::Pending->value)
                ->whereDate('due_date', '<', $today);
        }

        return $query
            ->orderByRaw("case when status = ? and due_date < ? then 0 when status = ? then 1 else 2 end", [
                TaskStatus::Pending->value,
                $today,
                TaskStatus::Pending->value,
            ])
            ->orderByRaw('case when priority = ? then 0 else 1 end', [TaskPriority::High->value])
            ->orderBy('due_date')
            ->orderBy('id');
    }

    private function authorizedCenter(User $user, int $centerId): Center
    {
        abort_unless($this->canAssign($user), 403);

        $center = $this->access->centerQuery($user)
            ->where('is_active', true)
            ->whereKey($centerId)
            ->first();

        if (! $center instanceof Center) {
            throw ValidationException::withMessages([
                'center_id' => 'Choose a center you are allowed to use.',
            ]);
        }

        return $center;
    }

    private function authorizedAssignee(User $actor, Center $center, int $assigneeId): User
    {
        $assignee = $this->assigneesFor($actor, (int) $center->id)
            ->first(fn (User $user): bool => (int) $user->id === $assigneeId);

        if (! $assignee instanceof User) {
            throw ValidationException::withMessages([
                'assignee_user_id' => $actor->isCenterManager()
                    ? 'Choose an employee of this center.'
                    : ($actor->isProjectHead()
                        ? 'Choose a Center Coordinator or Center Manager of this center.'
                        : 'Choose a Center Manager of this center.'),
            ]);
        }

        return $assignee;
    }

    /**
     * @return Collection<int, User>
     */
    /**
     * @return Collection<int, User>
     */
    private function coordinatorsForCenter(Center $center): Collection
    {
        return User::query()
            ->where('role', UserRole::CenterCoordinator->value)
            ->where('is_active', true)
            ->where('is_center_login', false)
            ->whereHas('coordinatedCenters', fn (Builder $query) => $query->where('centers.id', $center->id))
            ->orderBy('name')
            ->get(['id', 'name', 'employee_id', 'role', 'is_active']);
    }

    private function managersForCenter(Center $center): Collection
    {
        return User::query()
            ->where('role', UserRole::CenterManager->value)
            ->where('is_active', true)
            ->where('is_center_login', false)
            ->whereHas('managedCenters', fn (Builder $query) => $query->where('centers.id', $center->id))
            ->orderBy('name')
            ->get(['id', 'name', 'employee_id', 'role', 'is_active']);
    }

    /**
     * @return Collection<int, Employee>
     */
    private function employeesForCenter(Center $center): Collection
    {
        return Employee::query()
            ->where('status', true)
            ->where(function (Builder $query) use ($center): void {
                $query->where('center_id', $center->id)
                    ->orWhereHas('assignedCenters', fn (Builder $centers) => $centers->where('centers.id', $center->id));
            })
            ->whereHas('user', fn (Builder $account) => $account
                ->where('role', UserRole::Employee->value)
                ->where('is_active', true))
            ->with('user:id,name,employee_id,role,is_active')
            ->orderBy('full_name')
            ->get();
    }
}
