<?php

namespace App\Services\Tasks;

use App\Enums\UserRole;
use App\Models\Center;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Services\OrganizationAccessService;
use App\Services\ProfilePhotoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class TaskAccessService
{
    public function __construct(
        private readonly OrganizationAccessService $access,
        private readonly ProfilePhotoService $photos,
    ) {}

    public function canAssign(User $user): bool
    {
        return $user->isDirector()
            || $user->isProjectHead()
            || $user->isCenterCoordinator()
            || $user->isCenterManager();
    }

    public function canMonitor(User $user): bool
    {
        return $user->isAdmin() || $this->canAssign($user);
    }

    public function canViewShared(User $user): bool
    {
        return $this->canMonitor($user) || $user->isEmployeeUser();
    }

    public function rank(User $user): int
    {
        return match (true) {
            $user->isAdmin() => 60,
            $user->isDirector() => 50,
            $user->isProjectHead() => 40,
            $user->isCenterCoordinator() => 30,
            $user->isCenterManager() => 20,
            $user->isEmployeeUser() => 10,
            default => 0,
        };
    }

    /**
     * @return list<int>|null
     */
    public function visibleCenterIds(User $user): ?array
    {
        return $this->access->visibleCenterIds($user);
    }

    /**
     * @return Builder<Task>
     */
    public function scopedQuery(User $user): Builder
    {
        $query = Task::query();

        if ($user->isEmployeeUser()) {
            return $query->where('assignee_user_id', $user->id);
        }

        $centerIds = $this->visibleCenterIds($user);
        if ($centerIds === null) {
            return $query;
        }

        if ($centerIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('center_id', $centerIds);
    }

    public function canView(User $user, Task $task): bool
    {
        if ((int) $task->assignee_user_id === (int) $user->id) {
            return true;
        }

        if (! $this->canMonitor($user)) {
            return false;
        }

        $centerIds = $this->visibleCenterIds($user);
        if ($centerIds === null) {
            return true;
        }

        return in_array((int) $task->center_id, $centerIds, true);
    }

    public function canComplete(User $user, Task $task): bool
    {
        return (int) $task->assignee_user_id === (int) $user->id
            && $task->status !== \App\Enums\TaskStatus::Cancelled;
    }

    public function canEdit(User $user, Task $task): bool
    {
        return (int) $task->assigned_by_user_id === (int) $user->id
            && $task->status === \App\Enums\TaskStatus::Pending;
    }

    public function canCancel(User $user, Task $task): bool
    {
        return $this->canEdit($user, $task);
    }

    /**
     * @return Collection<int, Center>
     */
    public function centersFor(User $user): Collection
    {
        abort_unless($this->canViewShared($user) || $this->canAssign($user), 403);

        return $this->access->centerQuery($user)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function authorizedCenter(User $user, int $centerId, bool $forAssign = false): Center
    {
        abort_unless($forAssign ? $this->canAssign($user) : $this->canViewShared($user), 403);

        $center = $this->access->centerQuery($user)
            ->where('is_active', true)
            ->whereKey($centerId)
            ->first();

        abort_unless($center instanceof Center, 403, 'Choose a center you are allowed to use.');

        return $center;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function eligibleRoles(User $actor, Center $center): array
    {
        $roles = [];
        foreach ($this->eligibleAssignees($actor, $center) as $person) {
            $value = $person->roleEnum()->value;
            $roles[$value] = $person->roleEnum()->label();
        }

        $order = [
            UserRole::ProjectHead->value,
            UserRole::CenterCoordinator->value,
            UserRole::CenterManager->value,
            UserRole::Employee->value,
        ];

        $out = [];
        foreach ($order as $value) {
            if (isset($roles[$value])) {
                $out[] = ['value' => $value, 'label' => $roles[$value]];
            }
        }

        return $out;
    }

    /**
     * @return Collection<int, User>
     */
    public function eligibleAssignees(User $actor, Center $center, ?string $role = null): Collection
    {
        abort_unless($this->canAssign($actor), 403);
        $this->authorizedCenter($actor, (int) $center->id, true);

        $people = collect();
        $actorRank = $this->rank($actor);

        if ($actorRank > $this->rankForRole(UserRole::ProjectHead) && $actor->isDirector()) {
            $people = $people->merge($this->usersForCenterRole($center, UserRole::ProjectHead));
        }
        if ($actorRank > $this->rankForRole(UserRole::CenterCoordinator)) {
            $people = $people->merge($this->usersForCenterRole($center, UserRole::CenterCoordinator));
        }
        if ($actorRank > $this->rankForRole(UserRole::CenterManager)) {
            $people = $people->merge($this->usersForCenterRole($center, UserRole::CenterManager));
        }
        if ($actorRank > $this->rankForRole(UserRole::Employee)) {
            $people = $people->merge($this->employeesForCenter($center));
        }

        return $people
            ->filter(fn (User $user): bool => (int) $user->id !== (int) $actor->id)
            ->when($role, fn (Collection $rows) => $rows->filter(fn (User $user): bool => $user->role === $role))
            ->unique('id')
            ->sortBy(fn (User $user): string => mb_strtolower($user->name))
            ->values();
    }

    /**
     * @return Collection<int, User>
     */
    public function teamMembers(User $viewer, ?int $centerId = null): Collection
    {
        abort_unless($this->canMonitor($viewer), 403);

        $centers = $this->centersFor($viewer);
        if ($centerId) {
            $centers = $centers->where('id', $centerId)->values();
        }

        $people = collect();
        foreach ($centers as $center) {
            $people = $people
                ->merge($this->usersForCenterRole($center, UserRole::ProjectHead))
                ->merge($this->usersForCenterRole($center, UserRole::CenterCoordinator))
                ->merge($this->usersForCenterRole($center, UserRole::CenterManager))
                ->merge($this->employeesForCenter($center));
        }

        $viewerRank = $this->rank($viewer);

        return $people
            ->filter(fn (User $user): bool => $viewer->isAdmin() || $this->rank($user) < $viewerRank || (int) $user->id === (int) $viewer->id)
            ->unique('id')
            ->sortBy(fn (User $user): string => mb_strtolower($user->name))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function personCard(User $user): array
    {
        $user->loadMissing('employee');

        return [
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'role_label' => $user->roleEnum()->label(),
            'designation' => $this->designation($user),
            'photo_url' => $this->photos->userUrl($user),
            'initials' => $this->initials($user->name),
        ];
    }

    public function designation(User $user): string
    {
        if ($user->isEmployeeUser()) {
            $designation = trim((string) ($user->employee?->designation ?? ''));

            return $designation !== '' ? $designation : 'Employee';
        }

        return $user->roleEnum()->label();
    }

    public function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = collect($parts)
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        return $letters !== '' ? $letters : 'U';
    }

    private function rankForRole(UserRole $role): int
    {
        return match ($role) {
            UserRole::Admin => 60,
            UserRole::Director => 50,
            UserRole::ProjectHead => 40,
            UserRole::CenterCoordinator => 30,
            UserRole::CenterManager => 20,
            UserRole::Employee => 10,
            default => 0,
        };
    }

    /**
     * @return Collection<int, User>
     */
    private function usersForCenterRole(Center $center, UserRole $role): Collection
    {
        $query = User::query()
            ->where('role', $role->value)
            ->where('is_active', true)
            ->where('is_center_login', false)
            ->with('employee');

        match ($role) {
            UserRole::ProjectHead => $query->whereHas('headedCenters', fn (Builder $centers) => $centers->where('centers.id', $center->id)),
            UserRole::CenterCoordinator => $query->whereHas('coordinatedCenters', fn (Builder $centers) => $centers->where('centers.id', $center->id)),
            UserRole::CenterManager => $query->whereHas('managedCenters', fn (Builder $centers) => $centers->where('centers.id', $center->id)),
            default => $query->whereRaw('1 = 0'),
        };

        return $query->orderBy('name')->get();
    }

    /**
     * @return Collection<int, User>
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
            ->with(['user.employee'])
            ->orderBy('full_name')
            ->get()
            ->map(fn (Employee $employee): ?User => $employee->user)
            ->filter(fn (?User $account): bool => $account instanceof User)
            ->values();
    }
}
