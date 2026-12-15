<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Task;
use App\Services\Tasks\TaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function mine(Request $request): JsonResponse
    {
        $filter = $this->filter($request);
        $rows = $this->tasks->myTasks($request->user(), $filter);

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (Task $task): array => $task->toApiArray($request->user()))->values(),
        ]);
    }

    public function assigned(Request $request): JsonResponse
    {
        $filter = $this->filter($request);
        $rows = $this->tasks->assignedTasks($request->user(), $filter);

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn (Task $task): array => $task->toApiArray($request->user()))->values(),
        ]);
    }

    public function form(Request $request): JsonResponse
    {
        abort_unless($this->tasks->canAssign($request->user()), 403);

        return response()->json([
            'success' => true,
            'data' => [
                'centers' => $this->tasks->centersFor($request->user())
                    ->map(fn ($center): array => ['id' => $center->id, 'name' => $center->name])
                    ->values(),
                'priorities' => [
                    ['value' => 'normal', 'label' => 'Normal'],
                    ['value' => 'high', 'label' => 'High'],
                ],
            ],
        ]);
    }

    public function assignees(Request $request): JsonResponse
    {
        $centerId = $request->integer('center_id');
        $people = $this->tasks->assigneesFor($request->user(), $centerId);

        return response()->json([
            'success' => true,
            'data' => $people->map(fn ($user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ])->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $task = $this->tasks->assign($request->user(), $request->all());

        return response()->json([
            'success' => true,
            'message' => 'Task assigned.',
            'data' => $task->toApiArray($request->user()),
        ], 201);
    }

    public function complete(Request $request, Task $task): JsonResponse
    {
        $task = $this->tasks->complete($request->user(), $task);

        return response()->json([
            'success' => true,
            'data' => $task->toApiArray($request->user()),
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

    private function filter(Request $request): string
    {
        $filter = (string) $request->query('filter', 'all');

        return in_array($filter, ['all', 'pending', 'completed', 'overdue'], true) ? $filter : 'all';
    }
}
