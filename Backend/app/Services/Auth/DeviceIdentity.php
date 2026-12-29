<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Compares the registered mobile device with the identifiers sent by the app.
 * Raw device identifiers are never written to logs.
 */
final class DeviceIdentity
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return strlen($value) > 64 ? substr($value, 0, 64) : $value;
    }

    public static function fingerprint(?string $value): ?string
    {
        $value = self::normalize($value);

        return $value === null ? null : substr(hash('sha256', $value), 0, 12);
    }

    public static function isStable(?string $value): bool
    {
        $value = self::normalize($value);

        return $value !== null && str_starts_with($value, 'aid:') && strlen($value) >= 8;
    }

    /**
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     */
    public function matches(User $user, array $presented): bool
    {
        $bound = self::normalize($user->active_mobile_device_id);
        if ($bound === null) {
            return true;
        }

        foreach ($this->presented($presented) as $candidate) {
            if (hash_equals($bound, $candidate)) {
                return true;
            }
        }

        $stableBound = self::normalize($user->active_mobile_stable_device_id);
        if ($stableBound === null) {
            return false;
        }

        foreach ($this->presented($presented) as $candidate) {
            if (hash_equals($stableBound, $candidate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record a verified Android ID beside the original registration.
     * The original registered identifier is never replaced here.
     *
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     */
    public function rememberStableId(User $user, array $presented): void
    {
        $stable = self::normalize($presented['stable_device_id'] ?? null);
        if (! self::isStable($stable)) {
            $primary = self::normalize($presented['device_id'] ?? null);
            $stable = self::isStable($primary) ? $primary : null;
        }
        if ($stable === null) {
            return;
        }

        $bound = self::normalize($user->active_mobile_device_id);
        $legacy = self::normalize($presented['legacy_device_id'] ?? null);
        $alreadyStable = self::normalize($user->active_mobile_stable_device_id);
        $legacyProvesSameInstall = $bound !== null && $legacy !== null && hash_equals($bound, $legacy);
        $boundIsThisStable = $bound !== null && hash_equals($bound, $stable);

        if ($alreadyStable !== null && hash_equals($alreadyStable, $stable)) {
            return;
        }

        if ($alreadyStable !== null && ! hash_equals($alreadyStable, $stable)) {
            $this->log($user, 'stable_id_conflict_ignored', $presented);

            return;
        }

        if (! $legacyProvesSameInstall && ! $boundIsThisStable && $bound !== null) {
            return;
        }

        $user->forceFill([
            'active_mobile_stable_device_id' => $stable,
        ])->save();

        $this->log($user, 'stable_id_recorded', $presented);
    }

    /**
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     */
    public function log(User $user, string $reason, array $presented): void
    {
        Log::info('mobile_device_identity', [
            'user_id' => $user->id,
            'reason' => $reason,
            'policy_required' => $user->deviceRegistrationRequired(),
            'bound_fp' => self::fingerprint($user->active_mobile_device_id),
            'stable_bound_fp' => self::fingerprint($user->active_mobile_stable_device_id),
            'device_fp' => self::fingerprint($presented['device_id'] ?? null),
            'legacy_fp' => self::fingerprint($presented['legacy_device_id'] ?? null),
            'stable_fp' => self::fingerprint($presented['stable_device_id'] ?? null),
        ]);
    }

    /**
     * @param  array{device_id?: ?string, legacy_device_id?: ?string, stable_device_id?: ?string}  $presented
     * @return list<string>
     */
    private function presented(array $presented): array
    {
        $values = [];
        foreach (['device_id', 'legacy_device_id', 'stable_device_id'] as $key) {
            $value = self::normalize($presented[$key] ?? null);
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }
}
