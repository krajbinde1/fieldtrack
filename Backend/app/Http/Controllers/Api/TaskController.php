<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Models\TaskStep;
use App\Models\User;
use App\Services\Tasks\TaskAccessService;
use App\Services\Tasks\TaskService;
use App\Services\Tasks\TaskStepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskAccessService $access,
        private readonly TaskStepService $steps,
    ) {}

    public function mine(Request $request): JsonResponse
    {
        $rows = $this->tasks->myTasks($request->user(), $this->filter($request), $this->filters($request));

        return $this->list($request, $rows);
    }

    public function assigned(Request $request): JsonResponse
    {
        $rows = $this->tasks->assignedTasks($request->user(), $this->filter($request), $this->filters($request));

        return $this->list($request, $rows);
    }

    public function team(Request $request): JsonResponse
    {
        $rows = $this->tasks->teamTasks($request->user(), $this->filters($request));

        return $this->list($request, $rows);
    }

    public function scope(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canViewShared($user), 403);
        $people = $this->tasks->filterPeople($user);

        return response()->json([
            'success' => true,
            'data' => [
                'centers' => $this->access->centersFor($user)->map(fn ($center): array => [
                    'id' => $center->id,
                    'name' => $center->name,
                ])->values(),
                'people' => $people->map(fn (User $person): array => $this->access->personCard($person))->values(),
                'can_assign' => $this->tasks->canAssign($user),
                'can_monitor' => $this->tasks->canMonitor($user),
            ],
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->authorize('viewAny', Task::class);
        abort_unless($this->tasks->canMonitor($user), 403);

        return response()->json([
            'success' => true,
            'data' => [
                'counts' => $this->tasks->dashboardCounts($user, $this->filters($request)),
                'can_assign' => $this->tasks->canAssign($user),
                'centers' => $this->tasks->centersFor($user)->map(fn ($center): array => [
                    'id' => $center->id,
                    'name' => $center->name,
                ])->values(),
            ],
        ]);
    }

    public function centers(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->tasks->centerSummaries($request->user(), $this->filters($request)),
        ]);
    }

    public function centerShow(Request $request, int $center): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->tasks->centerDetail($request->user(), $center, $this->filters($request)),
        ]);
    }

    public function people(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->tasks->teamSummaries($request->user(), $this->filters($request)),
        ]);
    }

    public function personShow(Request $request, int $user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->tasks->personDetail($request->user(), $user, $this->filters($request)),
        ]);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $this->authorize('view', $task);
        $task = $this->tasks->findVisible($request->user(), (int) $task->id);

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function form(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->tasks->canAssign($user), 403);
        $centers = $this->tasks->centersFor($user);

        return response()->json([
            'success' => true,
            'data' => [
                'centers' => $centers->map(fn ($center): array => ['id' => $center->id, 'name' => $center->name])->values(),
                'selected_center_id' => $centers->count() === 1 ? $centers->first()->id : null,
                'priorities' => [
                    ['value' => 'normal', 'label' => 'Normal'],
                    ['value' => 'high', 'label' => 'High'],
                ],
                'assigned_by' => $this->access->personCard($user),
                'assigned_date_label' => now(\App\Support\AttendanceCalendar::TIMEZONE)->format('d M Y, h:i A'),
            ],
        ]);
    }

    public function roles(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->tasks->rolesFor($request->user(), $request->integer('center_id')),
        ]);
    }

    public function assignees(Request $request): JsonResponse
    {
        $people = $this->tasks->assigneesFor(
            $request->user(),
            $request->integer('center_id'),
            $request->query('role') ? (string) $request->query('role') : null,
        );

        return response()->json([
            'success' => true,
            'data' => $people->map(fn (User $user): array => $this->access->personCard($user))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Task::class);
        $task = $this->tasks->assign($request->user(), $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Task assigned.',
            'data' => $task->toApiArray($request->user(), true),
        ], 201);
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->authorize('update', $task);
        $task = $this->tasks->update($request->user(), $task, $request->all());

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function complete(Request $request, Task $task): JsonResponse
    {
        $this->authorize('complete', $task);
        $task = $this->tasks->complete($request->user(), $task, $request->input('remarks'));

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function reopen(Request $request, Task $task): JsonResponse
    {
        $task = $this->tasks->reopen($request->user(), $task);

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user()),
        ]);
    }

    public function storeStep(Request $request, Task $task): JsonResponse
    {
        $this->authorize('view', $task);
        $task = $this->steps->add($request->user(), $task, $request->all());

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ], 201);
    }

    public function updateStep(Request $request, Task $task, TaskStep $step): JsonResponse
    {
        $this->authorize('view', $task);
        $task = $this->steps->update($request->user(), $task, $step, $request->all());

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function destroyStep(Request $request, Task $task, TaskStep $step): JsonResponse
    {
        $this->authorize('view', $task);
        $task = $this->steps->delete($request->user(), $task, $step);

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function reorderSteps(Request $request, Task $task): JsonResponse
    {
        $this->authorize('view', $task);
        $ids = $request->input('step_ids', []);
        $task = $this->steps->reorder($request->user(), $task, is_array($ids) ? $ids : []);

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    public function cancel(Request $request, Task $task): JsonResponse
    {
        $this->authorize('cancel', $task);
        $task = $this->tasks->cancel($request->user(), $task, $request->input('reason'));

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user(), true),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Task>  $rows
     */
    private function list(Request $request, $rows): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (Task $task): array => $task->toApiArray($request->user()))->values(),
        ]);
    }

    private function filter(Request $request): string
    {
        $filter = (string) $request->query('filter', $request->query('status', 'all'));

        return in_array($filter, ['all', 'pending', 'completed', 'overdue'], true) ? $filter : 'all';
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'status' => $this->filter($request),
            'assignment' => in_array($request->query('assignment'), ['all', 'assigned_by_me', 'assigned_to_me'], true)
                ? $request->query('assignment')
                : 'all',
            'center_id' => $request->integer('center_id') ?: null,
            'assigned_by_user_id' => $request->integer('assigned_by_user_id') ?: null,
            'assignee_user_id' => $request->integer('assignee_user_id') ?: null,
            'role' => $request->query('role'),
            'priority' => $request->query('priority'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'search' => $request->query('search'),
        ];
    }
}
