<?php

namespace App\Services\Tasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Center;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Services\Notifications\WalletNotifier;
use App\Support\AttendanceCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskService
{
    public function __construct(
        private readonly TaskAccessService $access,
        private readonly WalletNotifier $notifier,
        private readonly TaskStepService $steps,
    ) {}

    public function canAssign(User $user): bool
    {
        return $this->access->canAssign($user);
    }

    public function canViewOwn(User $user): bool
    {
        return $this->access->canViewShared($user);
    }

    public function canMonitor(User $user): bool
    {
        return $this->access->canMonitor($user);
    }

    /**
     * @return Collection<int, Center>
     */
    public function centersFor(User $user): Collection
    {
        return $this->access->centersFor($user);
    }

    /**
     * @return Collection<int, User>
     */
    public function assigneesFor(User $user, int $centerId, ?string $role = null): Collection
    {
        $center = $this->access->authorizedCenter($user, $centerId, true);

        return $this->access->eligibleAssignees($user, $center, $role);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function rolesFor(User $user, int $centerId): array
    {
        $center = $this->access->authorizedCenter($user, $centerId, true);

        return $this->access->eligibleRoles($user, $center);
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
        if (mb_strlen($title) > 255) {
            $errors['title'] = 'The task may not be greater than 255 characters.';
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

        $due = date('Y-m-d', strtotime($dueDate));
        $duplicate = Task::query()
            ->where('assigned_by_user_id', $actor->id)
            ->where('assignee_user_id', $assignee->id)
            ->where('center_id', $center->id)
            ->where('title', $title)
            ->whereDate('due_date', $due)
            ->where('created_at', '>=', now()->subSeconds(20))
            ->first();
        if ($duplicate instanceof Task) {
            return $duplicate->load(['center', 'assignee.employee', 'assignedBy.employee']);
        }

        $now = AttendanceCalendar::now();
        $task = DB::transaction(function () use ($actor, $center, $assignee, $title, $description, $due, $priority, $now): Task {
            $task = Task::query()->create([
                'center_id' => $center->id,
                'assignee_user_id' => $assignee->id,
                'assignee_employee_id' => $assignee->employee_id,
                'assigned_by_user_id' => $actor->id,
                'title' => $title,
                'description' => $description !== '' ? $description : null,
                'assigned_date' => $now->toDateString(),
                'assigned_at' => $now,
                'due_date' => $due,
                'priority' => $priority,
                'status' => TaskStatus::Pending,
            ]);
            $task->forceFill([
                'reference_number' => 'TSK-'.str_pad((string) $task->id, 6, '0', STR_PAD_LEFT),
            ])->save();
            $this->record($task, $actor, 'created', [
                'title' => $task->title,
                'due_date' => $due,
                'priority' => $priority->value,
            ]);

            return $task;
        });

        $task->load(['center', 'assignee.employee', 'assignedBy.employee']);
        $this->notifier->notify(
            $assignee,
            'task_assigned',
            'task-assigned:'.$task->id,
            'New Task Assigned',
            $task->title."\nAssigned by: ".$actor->name.' — '.$this->access->designation($actor)."\nDue Date: ".$task->due_date?->format('d M Y'),
            '/tasks/'.$task->id,
            [
                'task_id' => (string) $task->id,
                'web_route' => '/admin/task-details?task='.$task->id,
            ],
        );

        return $task;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $actor, Task $task, array $input): Task
    {
        abort_unless($this->access->canEdit($actor, $task), 403);

        $title = array_key_exists('title', $input) ? trim((string) $input['title']) : $task->title;
        $description = array_key_exists('description', $input) ? trim((string) $input['description']) : (string) $task->description;
        $dueDate = array_key_exists('due_date', $input) ? (string) $input['due_date'] : $task->due_date?->toDateString();
        $priority = array_key_exists('priority', $input)
            ? TaskPriority::tryFrom((string) $input['priority'])
            : $task->priority;

        $errors = [];
        if ($title === '') {
            $errors['title'] = 'Enter a task title.';
        }
        if ($dueDate === null || $dueDate === '' || strtotime($dueDate) === false) {
            $errors['due_date'] = 'Choose a due date.';
        }
        if (! $priority instanceof TaskPriority) {
            $errors['priority'] = 'Choose Normal or High priority.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $due = date('Y-m-d', strtotime((string) $dueDate));
        $changes = [];
        if ($title !== $task->title || $description !== (string) $task->description) {
            $changes['updated'] = ['title' => $title];
        }
        if ($due !== $task->due_date?->toDateString()) {
            $changes['due_date_changed'] = ['from' => $task->due_date?->toDateString(), 'to' => $due];
        }
        if ($priority !== $task->priority) {
            $changes['priority_changed'] = ['from' => $task->priority?->value, 'to' => $priority->value];
        }

        $task->forceFill([
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'due_date' => $due,
            'priority' => $priority,
        ])->save();

        foreach ($changes as $type => $payload) {
            $this->record($task, $actor, $type, $payload);
        }

        $task->load(['center', 'assignee.employee', 'assignedBy.employee']);
        if ($changes !== []) {
            $assignee = $task->assignee;
            if ($assignee instanceof User) {
                $type = isset($changes['due_date_changed']) ? 'task_due_date_changed' : 'task_updated';
                $this->notifier->notify(
                    $assignee,
                    $type,
                    $type.':'.$task->id.':'.$task->updated_at?->timestamp,
                    isset($changes['due_date_changed']) ? 'Due Date Changed' : 'Task Updated',
                    $task->title."\nDue Date: ".$task->due_date?->format('d M Y'),
                    '/tasks/'.$task->id,
                    ['task_id' => (string) $task->id, 'web_route' => '/admin/task-details?task='.$task->id],
                );
            }
        }

        return $task;
    }

    public function complete(User $actor, Task $task, ?string $remarks = null): Task
    {
        abort_unless($this->access->canComplete($actor, $task), 403);
        abort_unless($this->access->canView($actor, $task), 403);
        if ($task->status === TaskStatus::Completed) {
            return $task->load(['center', 'assignee.employee', 'assignedBy.employee', 'completedBy']);
        }
        if ($task->status === TaskStatus::Cancelled) {
            throw ValidationException::withMessages(['status' => 'Cancelled tasks cannot be completed.']);
        }
        $this->steps->assertParentCompletable($task);

        $task->forceFill([
            'status' => TaskStatus::Completed,
            'completed_at' => AttendanceCalendar::now(),
            'completed_by_user_id' => $actor->id,
            'completion_remarks' => filled($remarks) ? trim((string) $remarks) : $task->completion_remarks,
        ])->save();
        $this->record($task, $actor, 'completed', [
            'remarks' => $task->completion_remarks,
            'late' => TaskStatusCalculator::completedLate($task->fresh()),
        ]);
        $task->load(['center', 'assignee.employee', 'assignedBy.employee', 'completedBy']);

        $creator = $task->assignedBy;
        if ($creator instanceof User && ! $creator->is($actor)) {
            $this->notifier->notify(
                $creator,
                'task_completed',
                'task-completed:'.$task->id,
                'Task Completed',
                $task->title."\nCompleted by: ".$actor->name,
                '/tasks/'.$task->id,
                [
                    'task_id' => (string) $task->id,
                    'web_route' => '/admin/task-details?task='.$task->id,
                ],
            );
        }

        return $task;
    }

    public function reopen(User $actor, Task $task): Task
    {
        abort_unless($this->access->canComplete($actor, $task), 403);
        if ($task->status === TaskStatus::Pending) {
            return $task->load(['center', 'assignee.employee', 'assignedBy.employee']);
        }
        abort_unless($task->status === TaskStatus::Completed, 403);

        $task->forceFill([
            'status' => TaskStatus::Pending,
            'completed_at' => null,
            'completed_by_user_id' => null,
        ])->save();
        $this->record($task, $actor, 'reopened');

        return $task->load(['center', 'assignee.employee', 'assignedBy.employee']);
    }

    public function cancel(User $actor, Task $task, ?string $reason = null): Task
    {
        abort_unless($this->access->canCancel($actor, $task), 403);

        $task->forceFill([
            'status' => TaskStatus::Cancelled,
            'cancelled_at' => AttendanceCalendar::now(),
            'cancelled_by_user_id' => $actor->id,
            'cancellation_reason' => filled($reason) ? trim((string) $reason) : null,
        ])->save();
        $this->record($task, $actor, 'cancelled', ['reason' => $task->cancellation_reason]);

        return $task->load(['center', 'assignee.employee', 'assignedBy.employee']);
    }

    public function findVisible(User $user, int $taskId): Task
    {
        $task = Task::query()->with(['center', 'assignee.employee', 'assignedBy.employee', 'completedBy.employee', 'events.actor', 'steps.completedBy', 'steps.createdBy', 'steps.updatedBy'])->findOrFail($taskId);
        abort_unless($this->access->canView($user, $task), 403);

        return $task;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Task>
     */
    public function myTasks(User $user, string $filter = 'all', array $filters = []): Collection
    {
        abort_unless($this->canViewOwn($user), 403);

        return $this->filteredQuery(
            Task::query()->where('assignee_user_id', $user->id),
            $user,
            array_merge($filters, ['status' => $filter === 'all' ? ($filters['status'] ?? 'all') : $filter]),
        )->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Task>
     */
    public function assignedTasks(User $user, string $filter = 'all', array $filters = []): Collection
    {
        abort_unless($this->canAssign($user), 403);

        return $this->filteredQuery(
            Task::query()->where('assigned_by_user_id', $user->id),
            $user,
            array_merge($filters, ['status' => $filter === 'all' ? ($filters['status'] ?? 'all') : $filter, 'assignment' => 'assigned_by_me']),
        )->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Task>
     */
    public function teamTasks(User $user, array $filters = []): Collection
    {
        abort_unless($this->access->canViewShared($user), 403);

        return $this->filteredQuery($this->access->scopedQuery($user), $user, $filters)->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{total: int, pending: int, completed: int, overdue: int}
     */
    public function dashboardCounts(User $user, array $filters = []): array
    {
        abort_unless($this->access->canMonitor($user), 403);

        return TaskStatusCalculator::counts($this->filteredQuery($this->access->scopedQuery($user), $user, $filters, false));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function centerSummaries(User $user, array $filters = []): array
    {
        abort_unless($this->access->canMonitor($user), 403);

        return $this->access->centersFor($user)->map(function (Center $center) use ($user, $filters): array {
            $counts = TaskStatusCalculator::counts(
                $this->filteredQuery($this->access->scopedQuery($user)->where('center_id', $center->id), $user, $this->countFilters($filters), false)
            );

            return [
                'id' => $center->id,
                'name' => $center->name,
                ...$counts,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function centerDetail(User $user, int $centerId, array $filters = []): array
    {
        abort_unless($this->access->canMonitor($user), 403);
        $center = $this->access->authorizedCenter($user, $centerId);
        $filters['center_id'] = $center->id;
        $tasks = $this->teamTasks($user, $filters);
        $people = $this->teamSummaries($user, $filters);

        return [
            'center' => ['id' => $center->id, 'name' => $center->name],
            'counts' => TaskStatusCalculator::counts($this->filteredQuery($this->access->scopedQuery($user)->where('center_id', $center->id), $user, $this->countFilters($filters), false)),
            'tasks' => $tasks->map(fn (Task $task): array => $task->toApiArray($user))->values()->all(),
            'employees' => $people,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function teamSummaries(User $user, array $filters = []): array
    {
        abort_unless($this->access->canMonitor($user), 403);
        $centerId = isset($filters['center_id']) ? (int) $filters['center_id'] : null;
        $members = $this->access->teamMembers($user, $centerId ?: null);
        if (! empty($filters['assignee_user_id'])) {
            $members = $members->where('id', (int) $filters['assignee_user_id'])->values();
        }
        if (! empty($filters['role'])) {
            $members = $members->filter(fn (User $member): bool => $member->role === $filters['role'] || $this->access->designation($member) === $filters['role'])->values();
        }

        return $members->map(function (User $member) use ($user, $filters): array {
            $query = $this->filteredQuery(
                $this->access->scopedQuery($user)->where('assignee_user_id', $member->id),
                $user,
                $filters,
                false,
            );
            $assignedCenters = $member->assignedCenterNames();

            return [
                ...$this->access->personCard($member),
                'centers' => $assignedCenters,
                'center_label' => $assignedCenters === [] ? '—' : implode(', ', $assignedCenters),
                ...TaskStatusCalculator::counts(
                    $this->filteredQuery(
                        $this->access->scopedQuery($user)->where('assignee_user_id', $member->id),
                        $user,
                        $this->countFilters($filters),
                        false,
                    ),
                ),
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function personDetail(User $user, int $personId, array $filters = []): array
    {
        abort_unless($this->access->canMonitor($user), 403);
        $person = $this->access->teamMembers($user)->firstWhere('id', $personId);
        abort_unless($person instanceof User, 403);
        $filters['assignee_user_id'] = $person->id;
        $tasks = $this->teamTasks($user, $filters);

        return [
            'person' => $this->access->personCard($person),
            'counts' => TaskStatusCalculator::counts($this->filteredQuery($this->access->scopedQuery($user)->where('assignee_user_id', $person->id), $user, $this->countFilters($filters), false)),
            'tasks' => $tasks->map(fn (Task $task): array => $task->toApiArray($user))->values()->all(),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    public function filterPeople(User $user): Collection
    {
        abort_unless($this->access->canViewShared($user), 403);

        $ids = $this->teamTasks($user)
            ->flatMap(fn (Task $task): array => [$task->assignee_user_id, $task->assigned_by_user_id])
            ->filter()
            ->unique()
            ->values();

        $people = User::query()->whereIn('id', $ids)->with('employee')->orderBy('name')->get();
        if ($this->canMonitor($user)) {
            $people = $this->access->teamMembers($user)->merge($people)->unique('id');
        }

        return $people
            ->sortBy(fn (User $person): string => mb_strtolower($person->name))
            ->values();
    }

    public function notifyDueAndOverdue(): int
    {
        $today = TaskStatusCalculator::today();
        $sent = 0;

        Task::query()
            ->with(['assignee', 'assignedBy'])
            ->where('status', TaskStatus::Pending->value)
            ->whereDate('due_date', $today)
            ->each(function (Task $task) use (&$sent): void {
                $assignee = $task->assignee;
                if (! $assignee instanceof User) {
                    return;
                }
                $this->notifier->notify(
                    $assignee,
                    'task_due_today',
                    'task-due-today:'.$task->id.':'.$task->due_date?->toDateString(),
                    'Task Due Today',
                    $task->title."\nDue Date: ".$task->due_date?->format('d M Y'),
                    '/tasks/'.$task->id,
                    ['task_id' => (string) $task->id, 'web_route' => '/admin/task-details?task='.$task->id],
                );
                $sent++;
            });

        Task::query()
            ->with(['assignee', 'assignedBy'])
            ->where('status', TaskStatus::Pending->value)
            ->whereDate('due_date', '<', $today)
            ->each(function (Task $task) use (&$sent): void {
                foreach ([$task->assignee, $task->assignedBy] as $recipient) {
                    if (! $recipient instanceof User) {
                        continue;
                    }
                    $this->notifier->notify(
                        $recipient,
                        'task_overdue',
                        'task-overdue:'.$task->id.':'.$recipient->id.':'.$task->due_date?->toDateString(),
                        'Task Overdue',
                        $task->title."\nDue Date: ".$task->due_date?->format('d M Y'),
                        '/tasks/'.$task->id,
                        ['task_id' => (string) $task->id, 'web_route' => '/admin/task-details?task='.$task->id],
                    );
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function countFilters(array $filters): array
    {
        $filters['status'] = 'all';

        return $filters;
    }

    /**
     * @param  Builder<Task>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Task>
     */
    public function filteredQuery(Builder $query, User $user, array $filters = [], bool $withRelations = true): Builder
    {
        if ($withRelations) {
            $query->with(['center:id,name', 'assignee:id,name,role,employee_id,profile_photo_path', 'assignee.employee', 'assignedBy:id,name,role,employee_id,profile_photo_path', 'assignedBy.employee', 'steps']);
        }

        $status = (string) ($filters['status'] ?? $filters['filter'] ?? 'all');
        TaskStatusCalculator::applyStatusFilter($query, $status === '' ? 'all' : $status);

        $assignment = (string) ($filters['assignment'] ?? 'all');
        if ($assignment === 'assigned_by_me') {
            $query->where('assigned_by_user_id', $user->id);
        } elseif ($assignment === 'assigned_to_me') {
            $query->where('assignee_user_id', $user->id);
        }

        if (! empty($filters['center_id'])) {
            $centerId = (int) $filters['center_id'];
            $visible = $this->access->visibleCenterIds($user);
            if ($visible !== null && ! in_array($centerId, $visible, true)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('center_id', $centerId);
            }
        }
        if (! empty($filters['assigned_by_user_id'])) {
            $query->where('assigned_by_user_id', (int) $filters['assigned_by_user_id']);
        }
        if (! empty($filters['assignee_user_id'])) {
            $query->where('assignee_user_id', (int) $filters['assignee_user_id']);
        }
        if (! empty($filters['priority']) && in_array($filters['priority'], ['normal', 'high'], true)) {
            $query->where('priority', $filters['priority']);
        }
        if (! empty($filters['role'])) {
            $role = (string) $filters['role'];
            $query->whereHas('assignee', function (Builder $assignee) use ($role): void {
                $assignee->where('role', $role)
                    ->orWhereHas('employee', fn (Builder $employee) => $employee->where('designation', $role));
            });
        }
        if (! empty($filters['from'])) {
            $query->whereDate('assigned_date', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('assigned_date', '<=', $filters['to']);
        }
        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('title', 'like', $search)
                    ->orWhereHas('assignee', fn (Builder $assignee) => $assignee->where('name', 'like', $search))
                    ->orWhereHas('assignedBy', fn (Builder $assigner) => $assigner->where('name', 'like', $search));
            });
        }

        $today = TaskStatusCalculator::today();

        return $query
            ->orderByRaw('case when status = ? and due_date < ? then 0 when status = ? then 1 else 2 end', [
                TaskStatus::Pending->value,
                $today,
                TaskStatus::Pending->value,
            ])
            ->orderByRaw('case when priority = ? then 0 else 1 end', [TaskPriority::High->value])
            ->orderBy('due_date')
            ->orderBy('id');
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

    private function authorizedCenter(User $user, int $centerId): Center
    {
        try {
            return $this->access->authorizedCenter($user, $centerId, true);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            throw ValidationException::withMessages([
                'center_id' => 'Choose a center you are allowed to use.',
            ]);
        }
    }

    private function authorizedAssignee(User $actor, Center $center, int $assigneeId): User
    {
        $assignee = $this->assigneesFor($actor, (int) $center->id)
            ->first(fn (User $user): bool => (int) $user->id === $assigneeId);

        if (! $assignee instanceof User) {
            throw ValidationException::withMessages([
                'assignee_user_id' => 'Choose an eligible lower-level team member of this center.',
            ]);
        }

        return $assignee;
    }
}
