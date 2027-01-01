<?php

namespace App\Filament\Resources\OrgUsers\Pages;

use App\Filament\Concerns\ConfiguresUserFormPage;
use App\Filament\Concerns\RevealsTemporaryPassword;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Filament\Support\AdminUserSecurityActions;
use App\Services\Auth\UserDevicePolicyService;
use App\Models\User;
use App\Services\OrganizationAccessService;
use App\Support\LoginId;
use App\Support\UserIdentity;
use Filament\Resources\Pages\EditRecord;

class EditOrgUser extends EditRecord
{
    use ConfiguresUserFormPage;
    use RevealsTemporaryPassword;

    protected static string $resource = OrgUserResource::class;

    /** @var array<string, int|string> */
    public array $teamReturn = [];

    private mixed $pendingPhoto = false;

    /** @var array<string, mixed> */
    private array $pendingSalary = [];

    /** @var array<string, mixed> */
    private array $pendingBank = [];

    private bool $pendingAllowMultipleAccounts = false;

    private ?int $pendingAuthorizedFinanceUserId = null;

    private bool $pendingMultipleAccountsTouched = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        foreach (['open_center', 'teamSearch', 'teamCenterId', 'teamRole', 'teamStatus'] as $key) {
            $value = request()->query($key);
            if (! is_string($value) || $value === '') {
                continue;
            }

            $this->teamReturn[$key] = $key === 'open_center' ? (int) $value : $value;
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        unset($data['password']);
        $data['device_registration_enabled'] = $record instanceof User ? $record->deviceRegistrationRequired() : true;
        $data['confirm_device_registration_change'] = false;
        $data['allow_multiple_accounts'] = $record instanceof User && $record->allow_multiple_accounts === true;
        $data['authorized_finance_user_id'] = $record instanceof User ? $record->authorized_finance_user_id : null;
        if ($record instanceof User) {
            $data['profile_photo_path'] = $record->employee?->profile_photo_path ?: $record->profile_photo_path;
            if ($record->employee) {
                $data = array_merge($data, app(\App\Services\Payroll\SalaryStructureForm::class)->fill($record->employee));
                $data = array_merge($data, app(\App\Services\Payroll\BankAccountForm::class)->fill($record->employee));
            }
        }

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $record = $this->getRecord();
        $this->pendingPhoto = array_key_exists('profile_photo_path', $data) ? $data['profile_photo_path'] : false;
        $this->pendingSalary = $record instanceof User && $record->employee
            ? app(\App\Services\Payroll\SalaryStructureForm::class)->extract($data)
            : [];
        $this->pendingBank = $record instanceof User && $record->employee
            ? app(\App\Services\Payroll\BankAccountForm::class)->extract($data)
            : [];
        unset($data['is_center_login'], $data['profile_photo_path'], $data['salary_type'], $data['salary_gross'], $data['salary_effective_from'], $data['salary_revision_reason'], $data['salary_deductions'], $data['bank_account_holder'], $data['bank_name'], $data['bank_account_number'], $data['bank_confirm_account_number'], $data['bank_ifsc'], $data['bank_branch'], $data['bank_account_type'], $data['bank_proof'], $data['confirm_device_registration_change']);

        $this->pendingMultipleAccountsTouched = false;
        $actorForMultiple = auth()->user();
        if ($actorForMultiple instanceof User && $actorForMultiple->isAdmin() && $record instanceof User && $record->isDirector()) {
            $this->pendingMultipleAccountsTouched = true;
            $this->pendingAllowMultipleAccounts = (bool) ($data['allow_multiple_accounts'] ?? false);
            $financeId = $data['authorized_finance_user_id'] ?? null;
            $this->pendingAuthorizedFinanceUserId = is_numeric($financeId) ? (int) $financeId : null;
        }
        unset($data['allow_multiple_accounts'], $data['authorized_finance_user_id']);

        $actor = auth()->user();
        if (! $actor instanceof User || ! $actor->isAdmin()) {
            unset($data['device_registration_enabled']);
        } elseif ($record instanceof User) {
            $next = (bool) ($data['device_registration_enabled'] ?? $record->deviceRegistrationRequired());
            if ($next !== $record->deviceRegistrationRequired()) {
                $confirmed = (bool) ($this->data['confirm_device_registration_change'] ?? false);
                app(UserDevicePolicyService::class)->set($actor, $record, $next, $confirmed);
            }
            unset($data['device_registration_enabled']);
        }

        $actor = auth()->user();
        $record = $this->getRecord();
        $access = app(OrganizationAccessService::class);

        if (! $actor instanceof User || ! $record instanceof User || ! $access->canChangeOrgUserRole($actor, $record)) {
            unset($data['role']);
        } else {
            $next = (string) ($data['role'] ?? $record->role);
            abort_unless(in_array($next, $access->assignableOrgUserRoles($actor, $record), true), 403);
            $data['role'] = $next;
        }

        $data['login_id'] = LoginId::resolveFromEmail(
            $data['login_id'] ?? null,
            $data['email'] ?? $this->record->email,
        );
        LoginId::assertUnique($data['login_id'], $this->record->id);
        UserIdentity::assertAvailable(
            (string) ($data['name'] ?? $this->record->name),
            (string) $data['login_id'],
            ignoreUserId: (int) $this->record->id,
            ignoreEmployeeId: $this->record->employee_id ? (int) $this->record->employee_id : null,
            attribute: 'login_id',
        );

        return $data;
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();
        if (! $record instanceof User) {
            return;
        }

        if ($this->pendingPhoto !== false) {
            app(\App\Services\ProfilePhotoPersister::class)->applyToUser($record->fresh(['employee']), $this->pendingPhoto);
        }

        $actor = auth()->user();
        if ($this->pendingMultipleAccountsTouched && $actor instanceof User && $record->isDirector()) {
            app(\App\Services\Auth\MultipleAccountService::class)->configure(
                $actor,
                $record->fresh(),
                $this->pendingAllowMultipleAccounts,
                $this->pendingAuthorizedFinanceUserId,
            );
        }

        $employee = $record->fresh(['employee'])?->employee;
        $actor = auth()->user();
        if ($employee instanceof \App\Models\Employee && $actor instanceof User && ($this->pendingSalary['salary_type'] ?? null)) {
            app(\App\Services\Payroll\SalaryStructureForm::class)->apply($actor, $employee, $this->pendingSalary, false);
            app(\App\Services\Payroll\BankAccountForm::class)->apply($actor, $employee->fresh(), $this->pendingBank, (string) ($this->pendingSalary['salary_type'] ?? $employee->salary_type));
        }
    }

    protected function getHeaderActions(): array
    {
        $record = $this->getRecord();

        return $record instanceof User
            ? [
                AdminUserSecurityActions::passwordManagement()->record($record),
                AdminUserSecurityActions::deviceRegistration()->record($record),
            ]
            : [];
    }

    public function content(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->components([
            \Filament\Schemas\Components\View::make('filament.partials.temporary-password-once'),
            ...parent::content($schema)->getComponents(),
        ]);
    }

    protected function getRedirectUrl(): ?string
    {
        $params = [];

        foreach (['open_center', 'teamSearch', 'teamCenterId', 'teamRole', 'teamStatus'] as $key) {
            $value = $this->teamReturn[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }

            $params[$key] = $key === 'open_center' ? (int) $value : (string) $value;
        }

        if ($params === []) {
            return parent::getRedirectUrl();
        }

        return OrgUserResource::getUrl('index').'?'.http_build_query($params);
    }
}
