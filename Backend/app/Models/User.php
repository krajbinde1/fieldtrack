<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'employee_id',
        'name',
        'email',
        'login_id',
        'password',
        'must_change_password',
        'role',
        'profile_photo_path',
        'is_active',
        'is_play_review',
        'device_registration_enabled',
        'allow_multiple_accounts',
        'authorized_finance_user_id',
        'is_center_login',
        'active_mobile_session_id',
        'active_mobile_device_id',
        'active_mobile_stable_device_id',
        'active_mobile_token_id',
        'active_mobile_login_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'is_play_review' => 'boolean',
            'device_registration_enabled' => 'boolean',
            'allow_multiple_accounts' => 'boolean',
            'authorized_finance_user_id' => 'integer',
            'is_center_login' => 'boolean',
            'active_mobile_login_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function authorizedFinance(): BelongsTo
    {
        return $this->belongsTo(self::class, 'authorized_finance_user_id');
    }

    public function directedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'director_project_assignments')
            ->withTimestamps();
    }

    public function headedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_head_assignments')
            ->withTimestamps();
    }

    public function headedCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'project_head_center_assignments')
            ->withTimestamps();
    }

    public function headedSchemes(): BelongsToMany
    {
        return $this->belongsToMany(Scheme::class, 'project_head_scheme_assignments')
            ->withTimestamps();
    }

    public function managedCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'center_manager_assignments')
            ->withTimestamps();
    }

    public function coordinatedCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'center_coordinator_assignments')
            ->withTimestamps();
    }

    public function directedCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'center_director_assignments')
            ->withTimestamps();
    }

    public function financeCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'center_finance_assignments')
            ->withTimestamps();
    }

    public function qaCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'center_qa_assignments')
            ->withTimestamps();
    }

    public function centerLogin(): HasOne
    {
        return $this->hasOne(Center::class, 'login_user_id');
    }

    public function roleEnum(): UserRole
    {
        return UserRole::tryFromMixed($this->role);
    }

    public function hasRole(UserRole|string $role): bool
    {
        $expected = $role instanceof UserRole ? $role->value : $role;

        return $this->role === $expected;
    }

    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    public function isDirector(): bool
    {
        return $this->hasRole(UserRole::Director);
    }

    public function isAdminOrDirector(): bool
    {
        return $this->isAdmin() || $this->isDirector();
    }

    public function isCenterCoordinator(): bool
    {
        return $this->hasRole(UserRole::CenterCoordinator);
    }

    public function isProjectHead(): bool
    {
        return $this->hasRole(UserRole::ProjectHead);
    }

    public function isCenterManager(): bool
    {
        return $this->hasRole(UserRole::CenterManager);
    }

    public function isFinanceTeam(): bool
    {
        return $this->hasRole(UserRole::FinanceTeam);
    }

    public function isQaTeam(): bool
    {
        return $this->hasRole(UserRole::QaTeam);
    }

    public function isCenterLogin(): bool
    {
        return $this->is_center_login === true;
    }

    public function isEmployeeUser(): bool
    {
        return $this->hasRole(UserRole::Employee);
    }

    /**
     * Center names already assigned to this user. Empty for Admin.
     *
     * @return list<string>
     */
    public function assignedCenterNames(): array
    {
        $centers = match (true) {
            $this->isCenterLogin() => collect([$this->centerLogin])->filter(),
            $this->isDirector() => $this->directedCenters,
            $this->isCenterCoordinator() => $this->coordinatedCenters,
            $this->isProjectHead() => $this->headedCenters,
            $this->isCenterManager() => $this->managedCenters,
            $this->isQaTeam() => $this->qaCenters,
            $this->isFinanceTeam() => $this->financeCenters,
            $this->isEmployeeUser() => $this->employee?->assignedCenterRecords() ?? collect(),
            default => collect(),
        };

        return $centers
            ->sortBy('name')
            ->pluck('name')
            ->filter(fn ($name) => filled($name))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Mobile roles that bind to a single registered device.
     * Admin web login is never device-locked.
     */
    public function deviceRegistrationRequired(): bool
    {
        return $this->device_registration_enabled !== false;
    }

    public function shouldLockMobileDevice(): bool
    {
        if ($this->is_play_review || ! $this->deviceRegistrationRequired()) {
            return false;
        }

        return $this->isDirector()
            || $this->isProjectHead()
            || $this->isCenterCoordinator()
            || $this->isCenterManager()
            || $this->isQaTeam()
            || $this->isEmployeeUser();
    }

    public function hasRegisteredMobileDevice(): bool
    {
        return filled($this->active_mobile_device_id);
    }

    public function mobileNumber(): ?string
    {
        $employeeMobile = trim((string) ($this->employee?->mobile ?? ''));
        if ($employeeMobile !== '') {
            return $employeeMobile;
        }

        $loginId = trim((string) $this->login_id);

        return preg_match('/^[6-9][0-9]{9}$/', $loginId) === 1 ? $loginId : null;
    }

    public function deviceManagementRoleLabel(): string
    {
        $label = $this->roleEnum()->label();

        if (! $this->isEmployeeUser() || $this->employee === null) {
            return $label;
        }

        $designation = filled($this->employee->designation)
            ? trim((string) $this->employee->designation)
            : $this->employee->staffRoleEnum()->label();

        return filled($designation) ? $label.' · '.$designation : $label;
    }

    public function canLoginToMobile(): bool
    {
        if ($this->is_active !== true) {
            return false;
        }

        if (! in_array($this->role, UserRole::mobileValues(), true)) {
            return false;
        }

        if ($this->isEmployeeUser()) {
            return $this->employee !== null && $this->employee->status === true;
        }

        return true;
    }

    public function getFilamentName(): string
    {
        return (string) $this->name;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return app(\App\Services\ProfilePhotoService::class)->userUrl($this->loadMissing('employee'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'admin') {
            return false;
        }

        if ($this->is_active !== true) {
            return false;
        }

        return $this->roleEnum()->canAccessWeb();
    }
}
