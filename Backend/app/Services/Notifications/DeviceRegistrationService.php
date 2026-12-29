<?php

namespace App\Services\Notifications;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Auth\DeviceIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DeviceRegistrationService
{
    /**
     * @param  array{token: string, platform?: string|null, device_name?: string|null, installation_id: string}  $data
     */
    public function register(User $user, array $data): DeviceToken
    {
        $this->assertOwner($user, [
            'device_id' => (string) $data['installation_id'],
            'legacy_device_id' => $data['legacy_device_id'] ?? null,
            'stable_device_id' => $data['stable_device_id'] ?? null,
        ]);

        return DB::transaction(function () use ($user, $data): DeviceToken {
            $token = (string) $data['token'];
            DeviceToken::query()
                ->where('token', $token)
                ->where('user_id', '!=', $user->id)
                ->delete();

            $registration = DeviceToken::query()->updateOrCreate(
                ['token' => $token],
                [
                    'user_id' => $user->id,
                    'platform' => $data['platform'] ?? 'android',
                    'device_name' => $data['device_name'] ?? null,
                    'installation_id' => $data['installation_id'],
                    'firebase_project_id' => config('firebase.project_id') ?: null,
                    'last_used_at' => now(),
                ],
            );

            DeviceToken::query()
                ->where('user_id', $user->id)
                ->where('installation_id', $data['installation_id'])
                ->where('id', '!=', $registration->id)
                ->delete();

            return $registration;
        });
    }

    public function unregister(User $user, string $token, string $installationId): void
    {
        $this->assertOwner($user, ['device_id' => $installationId]);

        DeviceToken::query()
            ->where('user_id', $user->id)
            ->where('token', $token)
            ->where('installation_id', $installationId)
            ->delete();
    }

    /**
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     */
    private function assertOwner(User $user, array $presented): void
    {
        if ($user->is_active !== true || ! $user->canLoginToMobile()) {
            throw ValidationException::withMessages([
                'installation_id' => 'This account cannot register a mobile device.',
            ]);
        }

        $identity = app(DeviceIdentity::class);
        if ($user->deviceRegistrationRequired()
            && $user->shouldLockMobileDevice()
            && filled($user->active_mobile_device_id)
            && ! $identity->matches($user, $presented)
        ) {
            $identity->log($user, 'push_installation_mismatch', $presented);
            throw ValidationException::withMessages([
                'installation_id' => 'This installation is not registered to the signed-in account.',
            ]);
        }
    }
}
