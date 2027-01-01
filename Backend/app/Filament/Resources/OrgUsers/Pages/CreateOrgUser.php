<?php

namespace App\Filament\Resources\OrgUsers\Pages;

use App\Enums\UserRole;
use App\Filament\Concerns\ConfiguresUserFormPage;
use App\Filament\Resources\OrgUsers\OrgUserResource;
use App\Models\User;
use App\Services\OrganizationAccessService;
use App\Support\LoginId;
use App\Support\UserIdentity;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOrgUser extends CreateRecord
{
    use ConfiguresUserFormPage;

    protected static string $resource = OrgUserResource::class;

    protected bool $reusedExisting = false;

    /** @var list<int> */
    protected array $preservedCenterIds = [];

    protected ?string $preservedRelation = null;

    protected mixed $pendingPhoto = null;

    /** @var array<string, mixed> */
    protected array $pendingSalary = [];

    /** @var array<string, mixed> */
    protected array $pendingBank = [];

    protected bool $pendingAllowMultipleAccounts = false;

    protected ?int $pendingAuthorizedFinanceUserId = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $actor = auth()->user();
        abort_unless($actor !== null, 403);

        $allowed = app(OrganizationAccessService::class)->creatableOrgUserRoles($actor);
        abort_unless(in_array($data['role'] ?? '', $allowed, true), 403);

        $data['login_id'] = LoginId::resolveFromEmail(
            $data['login_id'] ?? null,
            $data['email'] ?? $this->data['email'] ?? null,
        );
        LoginId::assertUnique($data['login_id']);
        $role = (string) ($data['role'] ?? '');
        UserIdentity::assertAvailable(
            (string) ($data['name'] ?? ''),
            (string) $data['login_id'],
            allowManagerReuse: $role === UserRole::CenterManager->value,
            allowCoordinatorReuse: $role === UserRole::CenterCoordinator->value,
            attribute: 'login_id',
        );
        $data['must_change_password'] = $data['must_change_password'] ?? true;
        if (! $actor->isAdmin()) {
            unset($data['device_registration_enabled']);
        } else {
            $data['device_registration_enabled'] = array_key_exists('device_registration_enabled', $data)
                ? (bool) $data['device_registration_enabled']
                : true;
            if ($data['device_registration_enabled'] === false && ! (bool) ($this->data['confirm_device_registration_change'] ?? false)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'confirm_device_registration_change' => 'Confirm the device registration change before continuing.',
                ]);
            }
        }
        unset($data['confirm_device_registration_change']);
        $this->pendingAllowMultipleAccounts = $actor->isAdmin()
            && ($data['role'] ?? null) === UserRole::Director->value
            && (bool) ($data['allow_multiple_accounts'] ?? false);
        $financeId = $data['authorized_finance_user_id'] ?? null;
        $this->pendingAuthorizedFinanceUserId = $this->pendingAllowMultipleAccounts && is_numeric($financeId)
            ? (int) $financeId
            : null;
        unset($data['allow_multiple_accounts'], $data['authorized_finance_user_id']);
        $this->pendingPhoto = $data['profile_photo_path'] ?? null;
        $this->pendingSalary = app(\App\Services\Payroll\SalaryStructureForm::class)->extract($data);
        $this->pendingBank = app(\App\Services\Payroll\BankAccountForm::class)->extract($data);
        unset($data['is_center_login'], $data['profile_photo_path'], $data['salary_type'], $data['salary_gross'], $data['salary_effective_from'], $data['salary_revision_reason'], $data['salary_deductions'], $data['bank_account_holder'], $data['bank_name'], $data['bank_account_number'], $data['bank_confirm_account_number'], $data['bank_ifsc'], $data['bank_branch'], $data['bank_account_type'], $data['bank_proof']);

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $existing = UserIdentity::userByLogin((string) ($data['login_id'] ?? ''));
        $role = (string) ($data['role'] ?? '');
        $sameName = $existing instanceof User
            && UserIdentity::nameKey($existing->name) === UserIdentity::nameKey((string) ($data['name'] ?? ''));
        $reusable = $sameName && (
            ($role === UserRole::CenterManager->value && $existing->isCenterManager() && $existing->is_center_login !== true)
            || ($role === UserRole::CenterCoordinator->value && $existing->isCenterCoordinator() && $existing->is_center_login !== true)
        );

        if (! $reusable || ! $existing instanceof User) {
            return parent::handleRecordCreation($data);
        }

        $this->reusedExisting = true;
        $this->preservedRelation = $existing->isCenterCoordinator() ? 'coordinatedCenters' : 'managedCenters';
        $this->preservedCenterIds = $existing->{$this->preservedRelation}()->pluck('centers.id')->map(fn ($id): int => (int) $id)->all();

        return $existing;
    }

    protected function afterCreate(): void
    {
        if ($this->preservedRelation !== null && $this->preservedCenterIds !== []) {
            $this->record->{$this->preservedRelation}()->syncWithoutDetaching($this->preservedCenterIds);
        }

        if ($this->record instanceof User && $this->pendingPhoto) {
            app(\App\Services\ProfilePhotoPersister::class)->applyToUser($this->record->fresh(['employee']), $this->pendingPhoto);
        }

        $actor = auth()->user();
        if ($this->pendingAllowMultipleAccounts && $this->record instanceof User && $actor instanceof User && $actor->isAdmin() && $this->record->isDirector()) {
            app(\App\Services\Auth\MultipleAccountService::class)->configure(
                $actor,
                $this->record->fresh(),
                true,
                $this->pendingAuthorizedFinanceUserId,
            );
        }

        $actor = auth()->user();
        if ($this->record instanceof User && $actor instanceof User && $actor->isAdmin() && $this->record->device_registration_enabled === false) {
            \App\Models\UserDevicePolicyAudit::query()->create([
                'user_id' => $this->record->id,
                'previous_enabled' => true,
                'new_enabled' => false,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);
        }

        $employee = $this->record instanceof User ? $this->record->fresh(['employee'])?->employee : null;
        $actor = auth()->user();
        if ($employee instanceof \App\Models\Employee && $actor instanceof User && ($this->pendingSalary['salary_type'] ?? null)) {
            app(\App\Services\Payroll\SalaryStructureForm::class)->apply($actor, $employee, $this->pendingSalary, true);
            app(\App\Services\Payroll\BankAccountForm::class)->apply($actor, $employee->fresh(), $this->pendingBank, (string) $this->pendingSalary['salary_type']);
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        if ($this->reusedExisting) {
            return 'Existing user assigned to this center.';
        }

        return parent::getCreatedNotificationTitle();
    }
}
