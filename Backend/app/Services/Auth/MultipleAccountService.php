<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Exceptions\DeviceRegisteredException;
use App\Models\MobileAccountAudit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class MultipleAccountService
{
    public function __construct(
        private readonly MobileSessionService $sessions,
    ) {}

    public function columnsReady(): bool
    {
        return Schema::hasColumn('users', 'allow_multiple_accounts')
            && Schema::hasColumn('users', 'authorized_finance_user_id');
    }

    public function configure(User $actor, User $director, bool $enabled, ?int $financeUserId): User
    {
        abort_unless($actor->isAdmin(), 403);
        abort_unless($this->columnsReady(), 503, 'Multiple-account settings are not available until the database is updated.');
        abort_unless($director->isDirector(), 422, 'Allow Multiple Accounts is available only for Director users.');

        return DB::transaction(function () use ($actor, $director, $enabled, $financeUserId): User {
            $locked = User::query()->whereKey($director->id)->lockForUpdate()->firstOrFail();
            $previousFinanceId = $locked->authorized_finance_user_id ? (int) $locked->authorized_finance_user_id : null;
            $previousEnabled = $locked->allow_multiple_accounts === true;
            $finance = null;

            if ($enabled) {
                if ($financeUserId === null || $financeUserId < 1) {
                    throw ValidationException::withMessages([
                        'authorized_finance_user_id' => 'Select the Finance account this Director may add.',
                    ]);
                }

                $finance = User::query()->whereKey($financeUserId)->lockForUpdate()->first();
                if (! $finance instanceof User || ! $finance->isFinanceTeam() || $finance->is_active !== true) {
                    throw ValidationException::withMessages([
                        'authorized_finance_user_id' => 'Choose an active Finance Team account.',
                    ]);
                }

                $alreadyLinked = User::query()
                    ->where('allow_multiple_accounts', true)
                    ->where('authorized_finance_user_id', $finance->id)
                    ->where('id', '!=', $locked->id)
                    ->exists();
                if ($alreadyLinked) {
                    throw ValidationException::withMessages([
                        'authorized_finance_user_id' => 'This Finance account is already authorized for another Director.',
                    ]);
                }
            }

            $nextFinanceId = $enabled && $finance instanceof User ? (int) $finance->id : null;
            $changed = $previousEnabled !== $enabled || $previousFinanceId !== $nextFinanceId;
            if (! $changed) {
                return $locked;
            }

            $locked->forceFill([
                'allow_multiple_accounts' => $enabled,
                'authorized_finance_user_id' => $nextFinanceId,
            ])->save();

            if ($previousFinanceId !== null && $previousFinanceId !== $nextFinanceId) {
                $previous = User::query()->find($previousFinanceId);
                if ($previous instanceof User) {
                    $this->sessions->endSession($previous);
                }
            }

            $this->audit($enabled ? 'permission_granted' : 'permission_revoked', $actor, $locked, $finance, [
                'previous_enabled' => $previousEnabled,
                'enabled' => $enabled,
                'previous_finance_user_id' => $previousFinanceId,
                'finance_user_id' => $nextFinanceId,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     * @return array{token: string, session_id: string, device_id: string|null, user: User}
     */
    public function addFinanceAccount(User $director, string $loginId, string $password, array $presented): array
    {
        abort_unless($this->columnsReady(), 403, 'Multiple accounts are not available.');
        $director = $director->fresh();
        $this->assertDirectorMayAdd($director);

        $finance = User::query()
            ->where('login_id', $loginId)
            ->where('role', UserRole::FinanceTeam->value)
            ->first();

        if (! $finance instanceof User || ! Hash::check($password, $finance->password)) {
            throw ValidationException::withMessages([
                'login_id' => 'Invalid Finance login ID or password.',
            ]);
        }

        if ((int) $finance->id !== (int) $director->authorized_finance_user_id) {
            throw ValidationException::withMessages([
                'login_id' => 'This Finance account is not authorized for the signed-in Director.',
            ]);
        }

        if (! $finance->canLoginToMobile()) {
            throw ValidationException::withMessages([
                'login_id' => 'This Finance account is inactive.',
            ]);
        }

        try {
            $session = $this->sessions->startSession(
                $finance,
                $presented['device_id'] ?? null,
                $presented['legacy_device_id'] ?? null,
                $presented['stable_device_id'] ?? null,
            );
        } catch (DeviceRegisteredException) {
            throw $this->deviceBlocked();
        }

        $this->audit('account_added', $director, $director, $finance, [
            'device_fp' => DeviceIdentity::fingerprint($presented['device_id'] ?? null),
        ]);

        return [
            'token' => $session['token'],
            'session_id' => $session['session_id'],
            'device_id' => $session['device_id'],
            'user' => $finance->fresh(),
        ];
    }

    public function recordSwitch(User $actor, int $targetUserId): void
    {
        $pair = $this->pairFor($actor);
        if ($pair === null) {
            abort(403, 'Account switching is not authorized.');
        }

        [$director, $finance] = $pair;
        if ((int) $targetUserId !== (int) $director->id && (int) $targetUserId !== (int) $finance->id) {
            abort(403, 'That account is not part of the authorized pair.');
        }

        $target = (int) $targetUserId === (int) $director->id ? $director : $finance;
        $this->audit('account_switched', $actor, $director, $finance, [
            'target_user_id' => $target->id,
            'target_role' => $target->role,
        ]);
    }

    public function removeAdditional(User $actor): void
    {
        $pair = $this->pairFor($actor);
        if ($pair === null) {
            abort(403, 'No additional account is authorized.');
        }

        [, $finance] = $pair;
        $this->sessions->endSession($finance);
        $this->audit('account_removed', $actor, $pair[0], $finance);
    }

    public function logoutAll(User $actor): void
    {
        $pair = $this->pairFor($actor);
        if ($pair === null) {
            $this->sessions->endSession($actor);

            return;
        }

        [$director, $finance] = $pair;
        $this->sessions->endSession($director);
        $this->sessions->endSession($finance);
        $this->audit('logout_all', $actor, $director, $finance);
    }

    public function linkedDirectorForFinance(User $finance): ?User
    {
        if (! $this->columnsReady() || ! $finance->isFinanceTeam()) {
            return null;
        }

        return User::query()
            ->where('role', UserRole::Director->value)
            ->where('allow_multiple_accounts', true)
            ->where('authorized_finance_user_id', $finance->id)
            ->first();
    }

    public function switchingAuthorized(User $user): bool
    {
        if (! $this->columnsReady()) {
            return false;
        }

        if ($user->isDirector()) {
            return $user->allow_multiple_accounts === true
                && $user->authorizedFinance instanceof User
                && $user->authorizedFinance->isFinanceTeam()
                && $user->authorizedFinance->is_active === true;
        }

        return $this->linkedDirectorForFinance($user) instanceof User;
    }

    public function financeApprovedByLinkedDirector(User $finance, int $claimId): bool
    {
        $director = $this->linkedDirectorForFinance($finance);
        if (! $director instanceof User) {
            return false;
        }

        return \App\Models\ExpenseApproval::query()
            ->where('expense_claim_id', $claimId)
            ->where('user_id', $director->id)
            ->where('action', 'approved')
            ->exists();
    }

    /**
     * @return array{enabled: bool, can_add: bool, director_user_id: ?int, finance_user_id: ?int}
     */
    public function status(User $user): array
    {
        if (! $this->columnsReady()) {
            return [
                'enabled' => false,
                'can_add' => false,
                'director_user_id' => null,
                'finance_user_id' => null,
            ];
        }

        if ($user->isDirector() && $user->allow_multiple_accounts === true) {
            $finance = $user->authorizedFinance;

            return [
                'enabled' => $finance instanceof User && $finance->isFinanceTeam() && $finance->is_active === true,
                'can_add' => $finance instanceof User && $finance->isFinanceTeam() && $finance->is_active === true,
                'director_user_id' => (int) $user->id,
                'finance_user_id' => $finance instanceof User ? (int) $finance->id : null,
            ];
        }

        $director = $this->linkedDirectorForFinance($user);

        return [
            'enabled' => $director instanceof User,
            'can_add' => false,
            'director_user_id' => $director instanceof User ? (int) $director->id : null,
            'finance_user_id' => $director instanceof User ? (int) $user->id : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function audit(string $action, ?User $actor, ?User $director, ?User $finance, array $context = []): void
    {
        if (! Schema::hasTable('mobile_account_audits')) {
            return;
        }

        MobileAccountAudit::query()->create([
            'action' => $action,
            'actor_user_id' => $actor?->id,
            'director_user_id' => $director?->id,
            'finance_user_id' => $finance?->id,
            'subject_user_id' => $finance?->id ?? $director?->id,
            'context' => $context === [] ? null : $context,
            'occurred_at' => now(),
        ]);
    }

    private function assertDirectorMayAdd(User $director): void
    {
        if (! $director->isDirector() || $director->allow_multiple_accounts !== true || ! $director->canLoginToMobile()) {
            abort(403, 'Multiple accounts are not enabled for this Director.');
        }

        $finance = $director->authorizedFinance;
        if (! $finance instanceof User || ! $finance->isFinanceTeam() || $finance->is_active !== true) {
            abort(403, 'No Finance account is authorized for this Director.');
        }
    }

    /**
     * @return array{0: User, 1: User}|null
     */
    private function pairFor(User $user): ?array
    {
        if ($user->isDirector() && $this->switchingAuthorized($user)) {
            $finance = $user->authorizedFinance;

            return $finance instanceof User ? [$user, $finance] : null;
        }

        $director = $this->linkedDirectorForFinance($user);

        return $director instanceof User ? [$director, $user] : null;
    }

    private function deviceBlocked(): ValidationException
    {
        return ValidationException::withMessages([
            'login_id' => 'This Finance account is registered on another device. Contact Admin for a device change.',
        ]);
    }
}
