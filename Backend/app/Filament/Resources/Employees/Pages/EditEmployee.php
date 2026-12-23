<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Enums\CenterStaffRole;
use App\Filament\Concerns\ConfiguresUserFormPage;
use App\Filament\Concerns\RevealsTemporaryPassword;
use App\Filament\Support\AdminUserSecurityActions;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Models\Center;
use App\Models\Employee;
use App\Models\User;
use App\Services\CenterStaffCredentialService;
use App\Services\OrganizationAccessService;
use App\Services\TeamMemberDeletionGuard;
use App\Support\LoginId;
use App\Support\UserIdentity;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class EditEmployee extends EditRecord
{
    use ConfiguresUserFormPage;
    use RevealsTemporaryPassword;

    protected static string $resource = EmployeeResource::class;

    /** @var array<string, string> */
    public array $teamReturn = [];

    private ?string $pendingLoginId = null;

    /** @var array<string, mixed> */
    private array $pendingSalary = [];

    /** @var array<string, mixed> */
    private array $pendingBank = [];

    private mixed $pendingPhoto = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        foreach (['teamSearch', 'teamCenterId', 'teamRole', 'teamStatus'] as $key) {
            $value = request()->query($key);
            if (is_string($value) && $value !== '') {
                $this->teamReturn[$key] = $value;
            }
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $employee = $this->record;
        $data['login_id'] = $employee->user?->login_id;
        $data['scheme_name'] = $employee->center?->scheme?->name ?: '—';
        $data['center_manager_name'] = $employee->createdByUser?->name
            ?: $employee->center?->centerManagers->pluck('name')->join(', ')
            ?: '—';
        $data = array_merge($data, app(\App\Services\Payroll\SalaryStructureForm::class)->fill($employee));
        $data = array_merge($data, app(\App\Services\Payroll\BankAccountForm::class)->fill($employee));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        $submittedRole = (string) ($data['staff_role'] ?? $this->record->staff_role);
        if (CenterStaffCredentialService::rejectsLoginRole($submittedRole)) {
            throw ValidationException::withMessages([
                'data.staff_role' => 'You cannot assign this login role.',
            ]);
        }

        $centerId = $data['center_id'] ?? $this->record->center_id;

        if ($actor->isAdmin()) {
            $center = Center::query()->find($centerId);
            abort_unless($center !== null, 403);
        } else {
            $access = app(OrganizationAccessService::class);
            $centerIds = $access->visibleCenterIds($actor) ?? [];
            if (count($centerIds) === 1) {
                $data['center_id'] = $centerIds[0];
                $centerId = $centerIds[0];
            }

            $center = Center::query()->find($centerId);
            abort_unless(
                $center !== null && $access->canManageCenterUsers($actor, $center),
                403,
                'You can only manage users for your own Center.',
            );
        }

        if ($actor->isAdmin()) {
            $loginId = trim((string) ($data['login_id'] ?? ''));
            if ($loginId === '') {
                throw ValidationException::withMessages([
                    'data.login_id' => 'Enter a Login ID.',
                ]);
            }

            LoginId::assertUnique($loginId, $this->record->user?->id, 'data.login_id');
            $this->pendingLoginId = $loginId;
        }

        $role = CenterStaffRole::tryFromMixed($data['staff_role'] ?? $this->record->staff_role);
        $data['staff_role'] = $role->value;
        $data['designation'] = $role->label();
        if ($role !== CenterStaffRole::Mobilizer) {
            $data['travel_km_rate'] = null;
            $data['monthly_km_limit'] = null;
        }

        UserIdentity::assertAvailable(
            (string) ($data['full_name'] ?? $this->record->full_name),
            (string) ($data['mobile'] ?? $this->record->mobile),
            ignoreEmployeeId: (int) $this->record->id,
            ignoreUserId: $this->record->user?->id,
        );

        $this->pendingSalary = app(\App\Services\Payroll\SalaryStructureForm::class)->extract($data);
        $this->pendingBank = app(\App\Services\Payroll\BankAccountForm::class)->extract($data);
        $this->pendingPhoto = array_key_exists('profile_photo_path', $data) ? $data['profile_photo_path'] : false;
        unset($data['login_id'], $data['login_password'], $data['scheme_name'], $data['project_name'], $data['center_manager_name'], $data['salary_type'], $data['salary_gross'], $data['salary_effective_from'], $data['salary_revision_reason'], $data['salary_deductions'], $data['profile_photo_path'], $data['bank_account_holder'], $data['bank_name'], $data['bank_account_number'], $data['bank_confirm_account_number'], $data['bank_ifsc'], $data['bank_branch'], $data['bank_account_type'], $data['bank_proof']);

        return $data;
    }

    protected function getRedirectUrl(): ?string
    {
        if (auth()->user()?->isAdmin() !== true) {
            return parent::getRedirectUrl();
        }

        $params = ['open_center' => (int) $this->record->center_id];

        foreach (['teamSearch', 'teamCenterId', 'teamRole', 'teamStatus'] as $key) {
            $value = $this->teamReturn[$key] ?? null;
            if (is_string($value) && $value !== '') {
                $params[$key] = $value;
            }
        }

        return OrgUserResource::getUrl('index').'?'.http_build_query($params);
    }

    protected function getHeaderActions(): array
    {
        $actions = [
            EmployeeResource::resetPasswordAction(),
        ];

        $user = $this->record instanceof Employee ? $this->record->user : null;
        if ($user instanceof User && auth()->user()?->isAdmin() === true) {
            $actions[] = AdminUserSecurityActions::passwordManagement()->record($user);
            $actions[] = AdminUserSecurityActions::deviceRegistration()->record($user);
        }

        return $actions;
    }

    public function content(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\View::make('filament.partials.temporary-password-once'),
            ...parent::content($schema)->getComponents(),
        ]);
    }

    protected function afterSave(): void
    {
        $employee = $this->record->fresh(['user']);
        if (! $employee instanceof Employee) {
            return;
        }

        $user = $employee->user;
        if ($user === null) {
            return;
        }

        $payload = [
            'name' => $employee->full_name,
            'is_active' => (bool) $employee->status,
        ];

        if ($this->pendingLoginId !== null) {
            $payload['login_id'] = $this->pendingLoginId;
        }

        if (filled($employee->email)) {
            $payload['email'] = $employee->email;
        }

        try {
            $user->update($payload);
        } catch (QueryException $exception) {
            throw ValidationException::withMessages([
                'email' => 'Email must be unique.',
            ]);
        }

        if (! $employee->status) {
            app(TeamMemberDeletionGuard::class)->revokeAccess($user->fresh());
        }

        $actor = auth()->user();
        if ($actor instanceof User && ($this->pendingSalary['salary_type'] ?? null) !== null) {
            app(\App\Services\Payroll\SalaryStructureForm::class)->apply($actor, $employee, $this->pendingSalary, false);
            app(\App\Services\Payroll\BankAccountForm::class)->apply($actor, $employee->fresh(), $this->pendingBank, (string) ($this->pendingSalary['salary_type'] ?? $employee->salary_type));
        }

        if ($this->pendingPhoto !== false) {
            app(\App\Services\ProfilePhotoPersister::class)->applyToEmployee($employee->fresh(['user']), $this->pendingPhoto);
        }
    }
}
