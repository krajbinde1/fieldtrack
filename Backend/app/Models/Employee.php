<?php

namespace App\Models;

use App\Enums\CenterStaffRole;
use App\Services\TeamMemberDeletionGuard;
use App\Support\EmployeeCodeGenerator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Laravel\Sanctum\HasApiTokens;

class Employee extends Authenticatable
{
    use HasApiTokens, SoftDeletes;

    public const DELETE_BLOCKED_MESSAGE = 'Cannot delete this user because related records exist.';

    public const ADMIN_DELETE_BLOCKED_MESSAGE = TeamMemberDeletionGuard::EMPLOYEE_BLOCKED_MESSAGE;

    protected static function booted(): void
    {
        static::creating(function (Employee $employee): void {
            if (filled($employee->employee_code)) {
                return;
            }

            $employee->employee_code = EmployeeCodeGenerator::generateNext();
        });

        static::updating(function (Employee $employee): void {
            if (
                $employee->isDirty('employee_code')
                && filled($employee->getOriginal('employee_code'))
            ) {
                $employee->employee_code = $employee->getOriginal('employee_code');
            }
        });
    }

    public static function uniqueAmongActive(string $column, ?int $ignoreId = null): Unique
    {
        $rule = Rule::unique('employees', $column)->whereNull('deleted_at');

        if ($ignoreId !== null) {
            $rule->ignore($ignoreId);
        }

        return $rule;
    }

    protected $fillable = [
        'center_id',
        'full_name',
        'mobile',
        'email',
        'department',
        'designation',
        'joining_date',
        'last_working_date',
        'base_location',
        'profile_photo_path',
        'status',
        'salary',
        'salary_type',
        'salary_review_required',
        'daily_allowance',
        'travel_allowance',
        'travel_km_rate',
        'monthly_km_limit',
        'aadhaar_number',
        'pan_number',
        'bank_name',
        'account_number',
        'ifsc_code',
        'reporting_manager_id',
        'created_by_user_id',
        'staff_role',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'last_working_date' => 'date',
            'salary' => 'decimal:2',
            'salary_review_required' => 'boolean',
            'daily_allowance' => 'decimal:2',
            'travel_allowance' => 'decimal:2',
            'travel_km_rate' => 'decimal:2',
            'monthly_km_limit' => 'decimal:2',
            'status' => 'boolean',
        ];
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function staffRoleEnum(): CenterStaffRole
    {
        return CenterStaffRole::tryFromMixed($this->staff_role);
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(Center::class);
    }

    public function bankDetails(): HasMany
    {
        return $this->hasMany(EmployeeBankDetail::class);
    }

    public function assignedCenters(): BelongsToMany
    {
        return $this->belongsToMany(Center::class, 'employee_center_assignments')->withTimestamps();
    }

    /**
     * @return list<int>
     */
    public function assignedCenterIds(): array
    {
        $ids = $this->relationLoaded('assignedCenters')
            ? $this->assignedCenters->pluck('id')
            : $this->assignedCenters()->pluck('centers.id');

        return $ids
            ->push($this->center_id)
            ->filter(fn ($id): bool => filled($id))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Center>
     */
    public function assignedCenterRecords(): Collection
    {
        $centers = $this->relationLoaded('assignedCenters')
            ? $this->assignedCenters
            : $this->assignedCenters()->get();

        if ($this->center !== null) {
            $centers = $centers->push($this->center);
        }

        return $centers->unique('id')->sortBy('name')->values();
    }

    /**
     * @return list<string>
     */
    public function assignedCenterNames(): array
    {
        return $this->assignedCenterRecords()
            ->pluck('name')
            ->filter(fn ($name): bool => filled($name))
            ->values()
            ->all();
    }

    public function isAssignedToCenter(int $centerId): bool
    {
        return in_array($centerId, $this->assignedCenterIds(), true);
    }

    public function assignCenter(int $centerId): void
    {
        $this->assignedCenters()->syncWithoutDetaching([$centerId]);

        if ($this->center_id === null) {
            $this->center_id = $centerId;
            $this->save();
        }
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function routePoints(): HasMany
    {
        return $this->hasMany(EmployeeRoutePoint::class);
    }

    public function admissions(): HasMany
    {
        return $this->hasMany(Admission::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function fieldActivities(): HasMany
    {
        return $this->hasMany(FieldActivity::class);
    }

    public function admissionTargets(): HasMany
    {
        return $this->hasMany(AdmissionTarget::class);
    }

    /**
     * Labels and counts of rows that block permanent deletion.
     * Attendance includes soft-deleted rows so a database cascade cannot remove them.
     * Sessions, tokens, and this employee's own center membership are not included.
     *
     * @return array<string, int>
     */
    public function deletionBlockers(): array
    {
        if ($this->getKey() === null) {
            return ['Related Records' => 1];
        }

        $accountId = $this->user()->value('id');

        return app(TeamMemberDeletionGuard::class)->blockersForEmployee(
            (int) $this->getKey(),
            $accountId !== null ? (int) $accountId : null,
        );
    }

    /**
     * True when any operational row references this employee or their login.
     * The login row itself is the account being removed, not a dependency.
     */
    public function hasRelatedRecords(): bool
    {
        return $this->deletionBlockers() !== [];
    }

    /**
     * Permanently removes this employee and their login only when nothing references them.
     * Operational rows are never deleted. A database error is treated as a blocked delete.
     */
    public function deleteIfUnused(): bool
    {
        if ($this->getKey() === null) {
            return false;
        }

        try {
            return DB::transaction(function (): bool {
                $employee = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

                if (! $employee instanceof self) {
                    return true;
                }

                $guard = app(TeamMemberDeletionGuard::class);
                $account = $employee->user()->lockForUpdate()->first();

                if ($account instanceof User && $guard->accountIsProtected($account)) {
                    return false;
                }

                if ($employee->deletionBlockers() !== []) {
                    return false;
                }

                if ($account instanceof User) {
                    $guard->revokeAccess($account);
                }

                if (DB::getSchemaBuilder()->hasTable('employee_center_assignments')) {
                    DB::table('employee_center_assignments')->where('employee_id', $employee->getKey())->delete();
                }

                if ($employee->forceDelete() !== true) {
                    return false;
                }

                if ($account instanceof User) {
                    $stillThere = User::query()->whereKey($account->getKey())->lockForUpdate()->first();

                    if ($stillThere instanceof User) {
                        $linkedId = $stillThere->employee_id !== null ? (int) $stillThere->employee_id : null;
                        $linkedToSomeoneElse = $linkedId !== null
                            && $linkedId !== (int) $employee->getKey()
                            && static::withTrashed()->whereKey($linkedId)->exists();

                        if ($guard->accountIsProtected($stillThere) || $linkedToSomeoneElse || $stillThere->delete() !== true) {
                            throw new QueryException(
                                DB::getDefaultConnection(),
                                'delete from users',
                                [],
                                new \PDOException('User account could not be deleted.'),
                            );
                        }
                    }
                }

                return true;
            });
        } catch (QueryException) {
            return false;
        }
    }

    public function displayLabel(): string
    {
        if (filled($this->employee_code)) {
            return "{$this->employee_code} — {$this->full_name}";
        }

        return $this->full_name;
    }

    public function assignmentLabel(): string
    {
        return $this->displayLabel();
    }

    public function scheme(): ?Scheme
    {
        return $this->center?->scheme;
    }
}
