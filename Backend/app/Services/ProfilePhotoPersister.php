<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use App\Support\PublicStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class ProfilePhotoPersister
{
    public function __construct(private readonly ProfilePhotoService $photos) {}

    public function applyToEmployee(Employee $employee, mixed $path): void
    {
        $normalized = $this->normalize($path);
        $current = $employee->profile_photo_path;

        if ($normalized === null) {
            $this->clearEmployee($employee, $current);

            return;
        }

        if ($normalized === $current) {
            return;
        }

        $stored = $this->finalize($normalized, $current);
        $employee->forceFill(['profile_photo_path' => $stored])->save();
        $employee->user?->forceFill(['profile_photo_path' => $stored])->save();
        $this->photos->deleteIfUnused($current, $stored);
    }

    public function applyToUser(User $user, mixed $path): void
    {
        $user->loadMissing('employee');
        $normalized = $this->normalize($path);
        $current = $user->employee?->profile_photo_path ?: $user->profile_photo_path;

        if ($normalized === null) {
            $this->clearUser($user, $current);

            return;
        }

        if ($normalized === $current) {
            return;
        }

        $stored = $this->finalize($normalized, $current);
        $user->forceFill(['profile_photo_path' => $stored])->save();
        $user->employee?->forceFill(['profile_photo_path' => $stored])->save();
        $this->photos->deleteIfUnused($current, $stored);
    }

    public function applyUploadToEmployee(Employee $employee, UploadedFile $file): void
    {
        $employee->loadMissing('user');
        $current = $employee->profile_photo_path ?: $employee->user?->profile_photo_path;
        $stored = $this->photos->store($file);
        $employee->forceFill(['profile_photo_path' => $stored])->save();
        $employee->user?->forceFill(['profile_photo_path' => $stored])->save();
        $employee->touch();
        $employee->user?->touch();
        $this->photos->deleteIfUnused($current, $stored);
    }

    public function applyUploadToUser(User $user, UploadedFile $file): void
    {
        $user->loadMissing('employee');
        $current = $user->employee?->profile_photo_path ?: $user->profile_photo_path;
        $stored = $this->photos->store($file);
        $user->forceFill(['profile_photo_path' => $stored])->save();
        $user->employee?->forceFill(['profile_photo_path' => $stored])->save();
        $user->touch();
        $user->employee?->touch();
        $this->photos->deleteIfUnused($current, $stored);
    }

    public function removeFromEmployee(Employee $employee): void
    {
        $this->applyToEmployee($employee, null);
    }

    public function removeFromUser(User $user): void
    {
        $this->applyToUser($user, null);
    }

    private function clearEmployee(Employee $employee, ?string $current): void
    {
        $userPath = $employee->user?->profile_photo_path;
        if (! filled($current) && ! filled($userPath)) {
            return;
        }

        $employee->forceFill(['profile_photo_path' => null])->save();
        $employee->user?->forceFill(['profile_photo_path' => null])->save();
        $employee->touch();
        $employee->user?->touch();
        $this->photos->deleteIfUnused($current);
        $this->photos->deleteIfUnused($userPath);
    }

    private function clearUser(User $user, ?string $current): void
    {
        if (! filled($current)) {
            return;
        }

        $user->forceFill(['profile_photo_path' => null])->save();
        $user->employee?->forceFill(['profile_photo_path' => null])->save();
        $user->touch();
        $user->employee?->touch();
        $this->photos->deleteIfUnused($current);
    }

    private function finalize(string $path, ?string $current): string
    {
        $relative = PublicStorage::relativePath($path) ?? $path;
        if (! Storage::disk('public')->exists($relative)) {
            return $relative;
        }

        $stored = $this->photos->storeFromPublicPath($relative);
        if ($stored !== $relative) {
            Storage::disk('public')->delete($relative);
        }

        return $stored;
    }

    private function normalize(mixed $path): ?string
    {
        if (is_array($path)) {
            $path = reset($path);
        }
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return PublicStorage::relativePath($path) ?? $path;
    }
}
