<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserDevicePolicyAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UserDevicePolicyService
{
    public function assertAdmin(?User $actor): void
    {
        abort_unless($actor instanceof User && $actor->isAdmin(), 403);
    }

    public function label(bool $enabled): string
    {
        return $enabled
            ? 'ON – Device Registration Required'
            : 'OFF – Device Registration Not Required';
    }

    public function set(User $actor, User $target, bool $enabled, bool $confirmed): User
    {
        $this->assertAdmin($actor);

        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirmed' => 'Confirm the device registration change before continuing.',
            ]);
        }

        return DB::transaction(function () use ($actor, $target, $enabled): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->device_registration_enabled !== false;

            if ($previous === $enabled) {
                return $locked;
            }

            $locked->forceFill([
                'device_registration_enabled' => $enabled,
            ])->save();

            UserDevicePolicyAudit::query()->create([
                'user_id' => $locked->id,
                'previous_enabled' => $previous,
                'new_enabled' => $enabled,
                'changed_by' => $actor->id,
                'changed_at' => now(),
            ]);

            return $locked->fresh();
        });
    }
}
