<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Center teams for Team Management.
 *
 * Center Managers are user accounts linked by center_manager_assignments.
 * primary_center_manager_id is only a fallback when that assignment row is missing.
 * This read model does not create users or rewrite assignments.
 */
final class TeamCenterDirectory
{
    /**
     * @return list<array{center: Center, manager: ?User, projectHeads: Collection<int, User>, employees: Collection<int, Employee>}>
     */
    public function grouped(User $actor): array
    {
        $centers = app(OrganizationAccessService::class)
            ->centerQuery($actor)
            ->with([
                'scheme:id,name',
                'primaryCenterManager',
                'centerManagers' => function ($relation): void {
                    $relation->where('users.role', UserRole::CenterManager->value)
                        ->where(function ($inner): void {
                            $inner->where('users.is_center_login', false)
                                ->orWhereNull('users.is_center_login');
                        })
                        ->orderBy('users.name');
                },
                'projectHeads' => function ($relation): void {
                    $relation->where('users.role', UserRole::ProjectHead->value)
                        ->orderBy('users.name');
                },
            ])
            ->orderBy('name')
            ->get();

        $centerIds = $centers
            ->map(fn (Center $center): int => (int) $center->id)
            ->all();

        $employees = app(OrganizationAccessService::class)
            ->employeeQuery($actor)
            ->with(['user', 'center', 'assignedCenters'])
            ->orderBy('full_name')
            ->get();

        $byCenter = [];
        foreach ($employees as $employee) {
            foreach ($employee->assignedCenterIds() as $centerId) {
                if (! in_array($centerId, $centerIds, true)) {
                    continue;
                }

                $byCenter[$centerId][] = $employee;
            }
        }

        $groups = [];
        foreach ($centers as $center) {
            $manager = $this->assignedManager($center);
            $members = collect($byCenter[(int) $center->id] ?? [])
                ->reject(function (Employee $employee) use ($manager): bool {
                    return $manager instanceof User
                        && $employee->user instanceof User
                        && (int) $employee->user->id === (int) $manager->id;
                })
                ->values();

            $groups[] = [
                'center' => $center,
                'manager' => $manager,
                'projectHeads' => $center->projectHeads
                    ->filter(fn (User $user): bool => $user->isProjectHead())
                    ->values(),
                'employees' => $members,
            ];
        }

        return $groups;
    }

    public function assignedManager(Center $center): ?User
    {
        $pivot = $center->relationLoaded('centerManagers')
            ? $center->centerManagers->first(fn (User $user): bool => $this->isDisplayedManager($user))
            : $center->centerManagers()
                ->where('users.role', UserRole::CenterManager->value)
                ->where(function ($query): void {
                    $query->where('users.is_center_login', false)
                        ->orWhereNull('users.is_center_login');
                })
                ->orderBy('users.name')
                ->first();

        if ($this->isDisplayedManager($pivot)) {
            return $pivot;
        }

        $primary = $center->relationLoaded('primaryCenterManager')
            ? $center->primaryCenterManager
            : $center->primaryCenterManager()->first();

        return $this->isDisplayedManager($primary) ? $primary : null;
    }

    private function isDisplayedManager(?User $user): bool
    {
        return $user instanceof User
            && $user->isCenterManager()
            && ! $user->isCenterLogin();
    }
}
