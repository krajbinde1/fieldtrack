<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserPasswordResetAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AdminPasswordManagementService
{
    public function __construct(
        private readonly MobileSessionService $sessions,
    ) {}

    public function assertAdmin(?User $actor): void
    {
        abort_unless($actor instanceof User && $actor->isAdmin(), 403);
    }

    public function currentPasswordCannotBeRetrieved(): string
    {
        return 'The current password cannot be retrieved. Passwords are stored as a secure hash.';
    }

    public function generateTemporaryPassword(): string
    {
        return Str::password(16, letters: true, numbers: true, symbols: true, spaces: false);
    }

    public function reset(User $actor, User $target, string $adminPassword, bool $confirmed): string
    {
        $this->assertAdmin($actor);

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirmed' => 'Confirm the password reset before continuing.',
            ]);
        }

        if (! Hash::check($adminPassword, $actor->password)) {
            throw ValidationException::withMessages([
                'admin_password' => 'Administrator re-authentication failed.',
            ]);
        }

        $temporary = $this->generateTemporaryPassword();

        DB::transaction(function () use ($actor, $target, $temporary): void {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'password' => Hash::make($temporary),
                'must_change_password' => true,
            ])->save();

            $this->invalidateCredentials($locked);

            UserPasswordResetAudit::query()->create([
                'user_id' => $locked->id,
                'reset_by' => $actor->id,
                'reset_at' => now(),
            ]);
        });

        return $temporary;
    }

    public function invalidateCredentials(User $user): void
    {
        $user->tokens()->delete();
        $this->sessions->endSession($user);

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if (Schema::hasTable('password_reset_tokens') && filled($user->email)) {
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        }

        $user->forceFill([
            'remember_token' => Str::random(60),
            'active_mobile_session_id' => null,
            'active_mobile_token_id' => null,
            'active_mobile_login_at' => null,
        ])->save();
    }
}
