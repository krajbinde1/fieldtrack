<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskAccessService;

class TaskPolicy
{
    public function __construct(private readonly TaskAccessService $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canViewShared($user);
    }

    public function view(User $user, Task $task): bool
    {
        return $this->access->canView($user, $task);
    }

    public function create(User $user): bool
    {
        return $this->access->canAssign($user);
    }

    public function update(User $user, Task $task): bool
    {
        return $this->access->canEdit($user, $task);
    }

    public function complete(User $user, Task $task): bool
    {
        return $this->access->canComplete($user, $task);
    }

    public function cancel(User $user, Task $task): bool
    {
        return $this->access->canCancel($user, $task);
    }

    public function delete(User $user, Task $task): bool
    {
        return false;
    }
}
