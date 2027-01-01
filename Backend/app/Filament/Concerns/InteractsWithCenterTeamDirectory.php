<?php

namespace App\Filament\Concerns;

use App\Enums\CenterStaffRole;
use App\Enums\UserRole;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use App\Services\CenterStaffCredentialService;
use App\Services\OrganizationAccessService;
use App\Services\ProfilePhotoPersister;
use App\Services\ProfilePhotoService;
use App\Services\TeamCenterDirectory;
use App\Services\TeamMemberDeletionGuard;
use App\Support\LoginId;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

trait InteractsWithCenterTeamDirectory
{
    use WithFileUploads;

    public string $teamSearch = '';

    public string $photoKind = '';

    public int $photoId = 0;

    public $teamPhoto = null;

    public string $teamCenterId = '';

    public string $teamRole = '';

    public string $teamStatus = '';

    /** @var list<int> */
    public array $openCenterIds = [];

    /** @var list<int> */
    public array $closedCenterIds = [];

    public bool $teamsExpanded = false;

    public string $blockedDeleteNotice = '';

    public string $blockedDeleteKind = '';

    public int $blockedDeleteId = 0;

    public string $pendingDeleteKind = '';

    public int $pendingDeleteId = 0;

    public string $pendingDeleteToken = '';

    public function updatedTeamSearch(): void
    {
        $this->closedCenterIds = [];
    }

    public function updatedTeamCenterId(): void
    {
        $this->closedCenterIds = [];
    }

    public function updatedTeamRole(): void
    {
        $this->closedCenterIds = [];
    }

    public function updatedTeamStatus(): void
    {
        $this->closedCenterIds = [];
    }

    public function setTeamCenterOpen(int $centerId, bool $open): void
    {
        $this->authorizeTeamCenter($centerId);

        if ($this->teamsExpanded) {
            $ids = array_map(
                static fn (array $center): int => (int) $center['id'],
                $this->centerTeamCards()['centers'],
            );
            $this->teamsExpanded = false;
            $this->openCenterIds = $this->idList($open ? $ids : array_diff($ids, [$centerId]));
            $this->closedCenterIds = $open ? [] : [$centerId];

            return;
        }

        if ($open) {
            $this->closedCenterIds = array_values(array_diff($this->idList($this->closedCenterIds), [$centerId]));
            $this->openCenterIds = $this->idList([...$this->openCenterIds, $centerId]);

            return;
        }

        $this->openCenterIds = array_values(array_diff($this->idList($this->openCenterIds), [$centerId]));
        $this->closedCenterIds = $this->idList([...$this->closedCenterIds, $centerId]);
    }

    public function expandAllTeams(): void
    {
        $this->teamsExpanded = true;
        $this->openCenterIds = [];
        $this->closedCenterIds = [];
    }

    public function collapseAllTeams(): void
    {
        $ids = array_map(
            static fn (array $center): int => (int) $center['id'],
            $this->centerTeamCards()['centers'],
        );
        $this->teamsExpanded = false;
        $this->openCenterIds = [];
        $this->closedCenterIds = $this->idList($ids);
    }

    /**
     * @return array{centers: list<array<string, mixed>>, centerOptions: array<int, string>, hasCenters: bool}
     */
    public function centerTeamCards(): array
    {
        $actor = auth()->user();
        if (! $actor instanceof User) {
            return ['centers' => [], 'centerOptions' => [], 'hasCenters' => false];
        }

        $needle = Str::lower(trim(Str::substr($this->teamSearch, 0, 80)));
        $role = $this->selectedTeamRole();
        $status = in_array($this->teamStatus, ['active', 'inactive'], true) ? $this->teamStatus : '';
        $centerFilter = (int) $this->teamCenterId;
        $openIds = $this->idList($this->openCenterIds);
        $closedIds = $this->idList($this->closedCenterIds);
        $access = app(OrganizationAccessService::class);
        $options = [];
        $centers = [];

        foreach (app(TeamCenterDirectory::class)->grouped($actor) as $group) {
            /** @var Center $center */
            $center = $group['center'];
            $centerId = (int) $center->id;
            $options[$centerId] = $center->name;

            if ($centerFilter > 0 && $centerFilter !== $centerId) {
                continue;
            }

            $managers = collect($group['managers'] ?? [])
                ->filter(fn ($user): bool => $user instanceof User)
                ->map(fn (User $user): array => $this->managerCard($actor, $access, $user, $centerId))
                ->values()
                ->all();
            $projectManagers = collect($group['projectHeads'] ?? [])
                ->map(fn (User $projectHead): array => $this->projectManagerCard($actor, $access, $projectHead, $centerId))
                ->values()
                ->all();
            $employees = $group['employees']
                ->map(fn (Employee $employee): array => $this->employeeCard($actor, $access, $employee, $centerId))
                ->values()
                ->all();
            $people = array_values(array_filter([...$managers, ...$projectManagers, ...$employees]));
            $activeCount = count(array_filter($people, fn (array $person): bool => $person['active'] === true));
            $centerText = Str::lower(trim($center->name.' '.($center->scheme?->name ?? '')));
            $centerTextHit = $needle !== '' && str_contains($centerText, $needle);
            $personHit = $needle !== '' && $this->peopleMatchSearch($people, $needle);
            $unfiltered = $needle === '' && $role === '' && $status === '';
            $restrictToSearch = $needle !== '' && ! $centerTextHit;
            $shown = array_values(array_filter(
                $people,
                function (array $person) use ($needle, $role, $status, $restrictToSearch): bool {
                    if (! $this->personMatchesRoleStatus($person, $role, $status)) {
                        return false;
                    }

                    return ! $restrictToSearch || $this->personMatchesSearch($person, $needle);
                },
            ));

            $visible = $unfiltered
                || ($centerTextHit && ($shown !== [] || $people === [] || ($role === '' && $status === '')))
                || ($shown !== [] && ($needle !== '' || $role !== '' || $status !== ''));

            if (! $visible) {
                continue;
            }

            $filterOpens = ($role !== '' || $status !== '') && $shown !== [];
            $searchOpens = $needle !== '' && $personHit;
            $isOpen = ! in_array($centerId, $closedIds, true)
                && ($this->teamsExpanded || in_array($centerId, $openIds, true) || $searchOpens || $filterOpens);

            $canAdd = $access->canManageCenterUsers($actor, $center);

            $centers[] = [
                'id' => $centerId,
                'name' => $center->name,
                'project' => filled($center->scheme?->name) ? $center->scheme->name : '—',
                'managerName' => $managers === []
                    ? 'Not assigned'
                    : collect($managers)->pluck('name')->filter()->join(', '),
                'hasManager' => $managers !== [],
                'total' => count($people),
                'active' => $activeCount,
                'inactive' => count($people) - $activeCount,
                'open' => $isOpen,
                'canAdd' => $canAdd,
                'addUrl' => $canAdd ? EmployeeResource::getUrl('create').'?center_id='.$centerId : null,
                'managers' => array_values(array_filter(
                    $shown,
                    fn (array $person): bool => $person['kind'] === 'manager',
                )),
                'projectManagers' => array_values(array_filter(
                    $shown,
                    fn (array $person): bool => $person['kind'] === 'project_head',
                )),
                'employees' => array_values(array_filter(
                    $shown,
                    fn (array $person): bool => $person['kind'] === 'employee',
                )),
            ];
        }

        return [
            'centers' => $centers,
            'centerOptions' => $options,
            'hasCenters' => $options !== [],
        ];
    }

    public function manageAdminPassword(int $userId, string $adminPassword, bool $confirmed): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->isAdmin(), 403);
        $target = User::query()->findOrFail($userId);
        $temporary = app(\App\Services\Auth\AdminPasswordManagementService::class)->reset($actor, $target, $adminPassword, $confirmed);
        if (method_exists($this, 'revealTemporaryPassword')) {
            $this->revealTemporaryPassword($temporary);
        }
        Notification::make()->title('Temporary password generated. Copy it now. It will not be shown again.')->success()->send();
    }

    public function toggleAdminDeviceRegistration(int $userId): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $actor->isAdmin(), 403);
        $target = User::query()->findOrFail($userId);
        $next = ! $target->deviceRegistrationRequired();
        app(\App\Services\Auth\UserDevicePolicyService::class)->set($actor, $target, $next, true);
        Notification::make()->title(app(\App\Services\Auth\UserDevicePolicyService::class)->label($next))->success()->send();
    }

    public function resetHierarchyPassword(string $kind, int $id): void
    {
        if ($kind === 'employee') {
            $employee = $this->authorizedEmployee($id);
            $password = app(CenterStaffCredentialService::class)->resetPassword($employee->loadMissing('user'));
            $this->passwordNotification($password);

            return;
        }

        $manager = $this->authorizedManager($id);
        $mobile = $this->managerMobile($manager);
        if ($mobile === null) {
            Notification::make()->title('This account has no registered mobile number.')->danger()->send();

            return;
        }

        try {
            $password = LoginId::defaultPasswordFromMobile($mobile);
        } catch (ValidationException) {
            Notification::make()->title('This account has no registered mobile number.')->danger()->send();

            return;
        }

        $manager->update([
            'password' => Hash::make($password),
            'must_change_password' => true,
        ]);
        $this->passwordNotification($password);
    }

    public function deleteHierarchyUser(string $kind, int $id): void
    {
        if (auth()->user()?->isAdmin() === true) {
            $this->reviewTeamDeletion($kind, $id);

            return;
        }

        if ($kind !== 'employee') {
            abort(403);
        }

        $employee = $this->authorizedEmployee($id);
        abort_unless(EmployeeResource::canDelete($employee), 403);

        if (! EmployeeResource::deleteManagedEmployee($employee)) {
            Notification::make()->title(Employee::DELETE_BLOCKED_MESSAGE)->danger()->send();

            return;
        }

        Notification::make()->title('User deleted.')->success()->send();
    }

    public function reviewTeamDeletion(string $kind, int $id): void
    {
        $this->abortUnlessAdmin();
        $this->clearPendingDeletion();

        $guard = app(TeamMemberDeletionGuard::class);
        if ($kind === 'employee') {
            $employee = $this->adminEmployee($id);
            $blockers = $employee->deletionBlockers();
            $intro = TeamMemberDeletionGuard::EMPLOYEE_BLOCKED_MESSAGE;
        } elseif ($kind === 'manager') {
            $manager = $this->adminManager($id);
            $blockers = $guard->blockersForUser($manager);
            $intro = TeamMemberDeletionGuard::MANAGER_BLOCKED_MESSAGE;
        } else {
            abort(403);
        }

        if ($blockers !== []) {
            $this->showBlockedDeletion($kind, $id, $guard->blockedMessage($intro, $blockers));

            return;
        }

        $this->pendingDeleteKind = $kind;
        $this->pendingDeleteId = $id;
        $this->pendingDeleteToken = (string) Str::uuid();
        $token = $this->pendingDeleteToken;
        $message = $kind === 'manager'
            ? 'Permanently delete this center manager and their login account? This cannot be undone.'
            : 'Permanently delete this employee and their login account? This cannot be undone.';

        $this->js(<<<JS
            if (window.confirm('{$message}')) {
                \$wire.confirmTeamDeletion('{$token}')
            } else {
                \$wire.cancelTeamDeletion()
            }
        JS);
    }

    public function confirmTeamDeletion(string $token): void
    {
        $this->abortUnlessAdmin();
        abort_unless($token !== '' && hash_equals($this->pendingDeleteToken, $token), 403);

        $kind = $this->pendingDeleteKind;
        $id = $this->pendingDeleteId;
        $this->clearPendingDeletion();

        $guard = app(TeamMemberDeletionGuard::class);

        if ($kind === 'employee') {
            $employee = $this->adminEmployee($id);
            if (! $employee->deleteIfUnused()) {
                $fresh = $employee->fresh();
                $blockers = $fresh instanceof Employee ? $fresh->deletionBlockers() : ['Related Records' => 1];
                if ($blockers === []) {
                    $blockers = ['Related Records' => 1];
                }
                $this->showBlockedDeletion($kind, $id, $guard->blockedMessage(TeamMemberDeletionGuard::EMPLOYEE_BLOCKED_MESSAGE, $blockers));

                return;
            }

            Notification::make()->title('Employee deleted.')->success()->send();

            return;
        }

        if ($kind !== 'manager') {
            abort(403);
        }

        $manager = $this->adminManager($id);
        if (! $guard->deleteUserIfUnused($manager)) {
            $fresh = $manager->fresh();
            $blockers = $fresh instanceof User ? $guard->blockersForUser($fresh) : ['Related Records' => 1];
            if ($blockers === []) {
                $blockers = ['Related Records' => 1];
            }
            $this->showBlockedDeletion($kind, $id, $guard->blockedMessage(TeamMemberDeletionGuard::MANAGER_BLOCKED_MESSAGE, $blockers));

            return;
        }

        Notification::make()->title('Center manager deleted.')->success()->send();
    }

    public function cancelTeamDeletion(): void
    {
        $this->abortUnlessAdmin();
        $this->clearPendingDeletion();
    }

    public function deactivateBlockedMember(): void
    {
        $this->abortUnlessAdmin();
        $kind = $this->blockedDeleteKind;
        $id = $this->blockedDeleteId;
        abort_unless($id > 0 && in_array($kind, ['employee', 'manager'], true), 403);

        $guard = app(TeamMemberDeletionGuard::class);

        if ($kind === 'employee') {
            $guard->deactivateEmployee($this->adminEmployee($id));
            Notification::make()->title('Employee deactivated.')->success()->send();
        } else {
            $guard->deactivateUser($this->adminManager($id));
            Notification::make()->title('Center manager deactivated.')->success()->send();
        }

        $this->dismissBlockedDeletion();
    }

    public function dismissBlockedDeletion(): void
    {
        $this->abortUnlessAdmin();
        $this->blockedDeleteNotice = '';
        $this->blockedDeleteKind = '';
        $this->blockedDeleteId = 0;
    }

    public function toggleHierarchyActive(string $kind, int $id): void
    {
        $guard = app(TeamMemberDeletionGuard::class);

        if ($kind === 'employee') {
            $employee = $this->authorizedEmployee($id);
            $active = ! (bool) $employee->status;
            $employee->update(['status' => $active]);
            $employee->user?->update(['is_active' => $active]);
            if (! $active && $employee->user instanceof User) {
                $guard->revokeAccess($employee->user);
            }

            return;
        }

        $manager = $this->authorizedManager($id);
        $active = ! (bool) $manager->is_active;
        $manager->update(['is_active' => $active]);
        if (! $active) {
            $guard->revokeAccess($manager);
        }
    }

    /**
     * @return array<string, string>
     */
    public function teamRoleOptions(): array
    {
        $options = [
            UserRole::CenterManager->value => UserRole::CenterManager->label(),
            UserRole::ProjectHead->value => UserRole::ProjectHead->label(),
        ];

        foreach (CenterStaffRole::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function projectManagerCard(User $actor, OrganizationAccessService $access, User $projectHead, int $centerId): array
    {
        $canManage = $access->canManageOrgUser($actor, $projectHead);

        return [
            'kind' => 'project_head',
            'id' => (int) $projectHead->id,
            'name' => $projectHead->name,
            'mobile' => '—',
            'email' => filled($projectHead->email) ? (string) $projectHead->email : '—',
            'login_id' => filled($projectHead->login_id) ? (string) $projectHead->login_id : '—',
            'role' => UserRole::ProjectHead->label(),
            'role_key' => UserRole::ProjectHead->value,
            'meta' => 'Project Manager',
            'active' => (bool) $projectHead->is_active,
            'editUrl' => $canManage ? $this->scopedEditUrl(OrgUserResource::getUrl('edit', ['record' => $projectHead]), $centerId) : null,
            'canReset' => false,
            'userId' => (int) $projectHead->id,
            'deviceRegistrationRequired' => $projectHead->deviceRegistrationRequired(),
            'canDelete' => false,
            'deleteMode' => 'standard',
            'canToggle' => false,
            'photoUrl' => app(ProfilePhotoService::class)->userUrl($projectHead),
            'initials' => app(ProfilePhotoService::class)->initials($projectHead->name),
            'canPhoto' => $canManage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function managerCard(User $actor, OrganizationAccessService $access, User $manager, int $centerId): array
    {
        $canManage = $access->canManageOrgUser($actor, $manager);
        $mobile = $this->managerMobile($manager);
        $adminDelete = $actor->isAdmin()
            && ! $manager->is($actor)
            && ! $manager->isAdmin()
            && ! $manager->isCenterLogin();

        return [
            'kind' => 'manager',
            'id' => (int) $manager->id,
            'name' => $manager->name,
            'mobile' => $mobile ?? '—',
            'email' => filled($manager->email) ? (string) $manager->email : '—',
            'login_id' => filled($manager->login_id) ? (string) $manager->login_id : '—',
            'role' => UserRole::CenterManager->label(),
            'role_key' => UserRole::CenterManager->value,
            'meta' => 'Center Manager',
            'active' => (bool) $manager->is_active,
            'editUrl' => $canManage ? $this->scopedEditUrl(OrgUserResource::getUrl('edit', ['record' => $manager]), $centerId) : null,
            'canReset' => $canManage && $mobile !== null,
            'userId' => (int) $manager->id,
            'deviceRegistrationRequired' => $manager->deviceRegistrationRequired(),
            'canDelete' => $adminDelete,
            'deleteMode' => $actor->isAdmin() ? 'admin' : 'standard',
            'canToggle' => $canManage,
            'photoUrl' => app(ProfilePhotoService::class)->userUrl($manager),
            'initials' => app(ProfilePhotoService::class)->initials($manager->name),
            'canPhoto' => $canManage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeCard(User $actor, OrganizationAccessService $access, Employee $employee, int $centerId): array
    {
        $protected = $this->employeeAccountIsProtected($employee);
        $canManage = ($actor->isAdmin() && ! $protected)
            || ($access->canManageCenterUsers($actor, $employee->center) && ! $protected);
        $self = $employee->user?->is($actor) ?? false;
        $role = $this->employeeRole($employee);

        return [
            'kind' => 'employee',
            'id' => (int) $employee->id,
            'name' => $employee->full_name,
            'mobile' => filled($employee->mobile) ? (string) $employee->mobile : '—',
            'email' => filled($employee->email)
                ? (string) $employee->email
                : (filled($employee->user?->email) ? (string) $employee->user->email : '—'),
            'login_id' => filled($employee->user?->login_id) ? (string) $employee->user->login_id : '—',
            'role' => $role['label'],
            'role_key' => $role['key'],
            'meta' => $employee->designation ?: 'Employee',
            'active' => (bool) $employee->status,
            'editUrl' => $canManage ? $this->scopedEditUrl(EmployeeResource::getUrl('edit', ['record' => $employee]), $centerId) : null,
            'canReset' => $canManage && $employee->user !== null && filled($employee->mobile),
            'userId' => (int) ($employee->user?->id ?? 0),
            'deviceRegistrationRequired' => $employee->user?->deviceRegistrationRequired() ?? true,
            'canDelete' => $canManage && ! $self && ($actor->isAdmin() || EmployeeResource::canDelete($employee)),
            'deleteMode' => $actor->isAdmin() ? 'admin' : 'standard',
            'canToggle' => $canManage && ! $self,
            'photoUrl' => app(ProfilePhotoService::class)->employeeUrl($employee),
            'initials' => app(ProfilePhotoService::class)->initials($employee->full_name),
            'canPhoto' => $canManage,
        ];
    }

    public function startPhotoUpdate(string $kind, int $id): void
    {
        $this->authorizePhotoTarget($kind, $id);
        $this->photoKind = $kind;
        $this->photoId = $id;
        $this->teamPhoto = null;
    }

    public function cancelPhotoUpdate(): void
    {
        $this->photoKind = '';
        $this->photoId = 0;
        $this->teamPhoto = null;
    }

    public function saveTeamPhoto(): void
    {
        $this->authorizePhotoTarget($this->photoKind, $this->photoId);
        $this->validate([
            'teamPhoto' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $file = $this->teamPhoto;
        abort_unless($file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile, 422);
        $uploaded = new \Illuminate\Http\UploadedFile($file->getRealPath(), $file->getClientOriginalName(), $file->getMimeType(), null, true);

        if ($this->photoKind === 'employee') {
            app(ProfilePhotoPersister::class)->applyUploadToEmployee($this->authorizedEmployee($this->photoId), $uploaded);
        } else {
            $user = $this->photoKind === 'manager'
                ? $this->authorizedManager($this->photoId)
                : User::query()->findOrFail($this->photoId);
            abort_unless(app(\App\Services\OrganizationAccessService::class)->canManageOrgUser(auth()->user(), $user), 403);
            app(ProfilePhotoPersister::class)->applyUploadToUser($user, $uploaded);
        }

        $this->cancelPhotoUpdate();
        Notification::make()->title('Profile photo updated.')->success()->send();
    }

    public function removeTeamPhoto(): void
    {
        $this->authorizePhotoTarget($this->photoKind, $this->photoId);
        if ($this->photoKind === 'employee') {
            app(ProfilePhotoPersister::class)->removeFromEmployee($this->authorizedEmployee($this->photoId));
        } else {
            $user = $this->photoKind === 'manager'
                ? $this->authorizedManager($this->photoId)
                : User::query()->findOrFail($this->photoId);
            abort_unless(app(\App\Services\OrganizationAccessService::class)->canManageOrgUser(auth()->user(), $user), 403);
            app(ProfilePhotoPersister::class)->removeFromUser($user);
        }

        $this->cancelPhotoUpdate();
        Notification::make()->title('Profile photo removed.')->success()->send();
    }

    private function authorizePhotoTarget(string $kind, int $id): void
    {
        abort_unless(in_array($kind, ['employee', 'manager', 'project_head'], true) && $id > 0, 403);
        if ($kind === 'employee') {
            $this->authorizedEmployee($id);

            return;
        }
        if ($kind === 'manager') {
            $this->authorizedManager($id);

            return;
        }

        $user = User::query()->find($id);
        abort_unless(
            $user instanceof User
            && app(\App\Services\OrganizationAccessService::class)->canManageOrgUser(auth()->user(), $user),
            403,
        );
    }

    /**
     * @return array{key: string, label: string}
     */
    private function employeeRole(Employee $employee): array
    {
        $raw = (string) ($employee->staff_role ?? '');
        $role = $raw === '' ? CenterStaffRole::Mobilizer : CenterStaffRole::tryFromMixed($raw);

        return ['key' => $role->value, 'label' => $role->label()];
    }

    /**
     * @param  list<array<string, mixed>>  $people
     */
    private function peopleMatchSearch(array $people, string $needle): bool
    {
        foreach ($people as $person) {
            if ($this->personMatchesSearch($person, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $person
     */
    private function personMatchesSearch(array $person, string $needle): bool
    {
        $blob = Str::lower(implode(' ', array_filter([
            $person['name'] ?? '',
            ($person['mobile'] ?? '') === '—' ? '' : ($person['mobile'] ?? ''),
            ($person['email'] ?? '') === '—' ? '' : ($person['email'] ?? ''),
            ($person['login_id'] ?? '') === '—' ? '' : ($person['login_id'] ?? ''),
            $person['role'] ?? '',
        ], fn (mixed $value): bool => filled($value))));

        return $needle !== '' && str_contains($blob, $needle);
    }

    /**
     * @param  array<string, mixed>  $person
     */
    private function personMatchesRoleStatus(array $person, string $role, string $status): bool
    {
        if ($role !== '' && ($person['role_key'] ?? '') !== $role) {
            return false;
        }

        if ($status === 'active') {
            return $person['active'] === true;
        }

        if ($status === 'inactive') {
            return $person['active'] !== true;
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return array<string, mixed>|null
     */
    private function shownPerson(array $people, string $kind): ?array
    {
        foreach ($people as $person) {
            if (($person['kind'] ?? '') === $kind) {
                return $person;
            }
        }

        return null;
    }

    private function authorizeTeamCenter(int $centerId): void
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User && $centerId > 0, 403);
        abort_unless(
            app(OrganizationAccessService::class)->centerQuery($actor)->whereKey($centerId)->exists(),
            403,
        );
    }

    private function authorizedEmployee(int $id): Employee
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $employee = EmployeeResource::getEloquentQuery()->with(['user', 'center'])->find($id);
        abort_unless($employee instanceof Employee, 404);

        if ($actor->isAdmin()) {
            abort_unless(! $this->employeeAccountIsProtected($employee), 403);
            abort_if($employee->user?->is($actor) === true, 403);

            return $employee;
        }

        abort_unless(
            app(OrganizationAccessService::class)->canManageCenterUsers($actor, $employee->center)
            && ! $this->employeeAccountIsProtected($employee),
            403,
        );

        return $employee;
    }

    private function adminEmployee(int $id): Employee
    {
        $this->abortUnlessAdmin();
        $employee = Employee::query()->with(['user', 'center'])->find($id);
        abort_unless($employee instanceof Employee, 404);
        abort_unless(! $this->employeeAccountIsProtected($employee), 403);
        abort_if($employee->user?->is(auth()->user()) === true, 403);

        return $employee;
    }

    private function adminManager(int $id): User
    {
        $actor = auth()->user();
        $this->abortUnlessAdmin();
        $manager = User::query()->find($id);
        abort_unless(
            $actor instanceof User
            && $manager instanceof User
            && $manager->isCenterManager()
            && ! $manager->isCenterLogin()
            && ! $manager->is($actor)
            && ! $manager->isAdmin()
            && app(OrganizationAccessService::class)->canManageOrgUser($actor, $manager),
            403,
        );

        return $manager;
    }

    private function abortUnlessAdmin(): void
    {
        abort_unless(auth()->user()?->isAdmin() === true, 403);
    }

    private function showBlockedDeletion(string $kind, int $id, string $message): void
    {
        $this->blockedDeleteKind = $kind;
        $this->blockedDeleteId = $id;
        $this->blockedDeleteNotice = $message;
        $lines = explode("\n", $message);

        Notification::make()
            ->title($lines[0])
            ->body(implode("\n", array_slice($lines, 1)))
            ->danger()
            ->persistent()
            ->send();
    }

    private function clearPendingDeletion(): void
    {
        $this->pendingDeleteKind = '';
        $this->pendingDeleteId = 0;
        $this->pendingDeleteToken = '';
    }

    private function scopedEditUrl(string $url, int $centerId): string
    {
        if (auth()->user()?->isAdmin() !== true || $centerId < 1) {
            return $url;
        }

        return $url.'?'.$this->teamReturnQuery($centerId);
    }

    private function teamReturnQuery(int $centerId): string
    {
        $params = ['open_center' => $centerId];

        foreach ([
            'teamSearch' => $this->teamSearch,
            'teamCenterId' => $this->teamCenterId,
            'teamRole' => $this->teamRole,
            'teamStatus' => $this->teamStatus,
        ] as $key => $value) {
            if ($value !== '') {
                $params[$key] = $value;
            }
        }

        return http_build_query($params);
    }

    private function restoreTeamDirectoryState(): void
    {
        $open = (int) request()->query('open_center', 0);
        if ($open > 0) {
            $this->openCenterIds = [$open];
        }

        foreach (['teamSearch', 'teamCenterId', 'teamRole', 'teamStatus'] as $field) {
            $value = request()->query($field);
            if (is_string($value)) {
                $this->{$field} = $value;
            }
        }
    }

    private function authorizedManager(int $id): User
    {
        $actor = auth()->user();
        $manager = User::query()->find($id);
        abort_unless(
            $actor instanceof User
            && $manager instanceof User
            && $manager->isCenterManager()
            && ! $manager->isCenterLogin()
            && app(OrganizationAccessService::class)->canManageOrgUser($actor, $manager),
            403,
        );

        return $manager;
    }

    private function employeeAccountIsProtected(Employee $employee): bool
    {
        $account = $employee->user;

        return $account instanceof User && $account->hasAnyRole([
            UserRole::Admin,
            UserRole::Director,
            UserRole::CenterCoordinator,
            UserRole::CenterManager,
        ]);
    }

    private function managerMobile(User $manager): ?string
    {
        $loginId = trim((string) $manager->login_id);

        return preg_match('/^[6-9][0-9]{9}$/', $loginId) === 1 ? $loginId : null;
    }

    /**
     * @param  list<mixed>  $ids
     * @return list<int>
     */
    private function idList(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $normalized[$id] = $id;
            }
        }

        return array_values($normalized);
    }

    private function passwordNotification(string $password): void
    {
        Notification::make()
            ->title(LoginId::defaultPasswordResetMessage($password))
            ->success()
            ->persistent()
            ->send();
    }

    private function selectedTeamRole(): string
    {
        $role = $this->teamRole;
        if (in_array($role, [UserRole::CenterManager->value, UserRole::ProjectHead->value], true)) {
            return $role;
        }

        return in_array($role, CenterStaffRole::values(), true) ? $role : '';
    }
}
