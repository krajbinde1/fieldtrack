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
            if (filled($current)) {
                $this->photos->delete($current);
                $employee->forceFill(['profile_photo_path' => null])->save();
                $employee->user?->forceFill(['profile_photo_path' => null])->save();
            }

            return;
        }

        if ($normalized === $current) {
            return;
        }

        $stored = $this->finalize($normalized, $current);
        $employee->forceFill(['profile_photo_path' => $stored])->save();
        $employee->user?->forceFill(['profile_photo_path' => $stored])->save();
    }

    public function applyToUser(User $user, mixed $path): void
    {
        $normalized = $this->normalize($path);
        $current = $user->employee?->profile_photo_path ?: $user->profile_photo_path;

        if ($normalized === null) {
            if (filled($current)) {
                $this->photos->delete($current);
                $user->forceFill(['profile_photo_path' => null])->save();
                $user->employee?->forceFill(['profile_photo_path' => null])->save();
            }

            return;
        }

        if ($normalized === $current) {
            return;
        }

        $stored = $this->finalize($normalized, $current);
        $user->forceFill(['profile_photo_path' => $stored])->save();
        $user->employee?->forceFill(['profile_photo_path' => $stored])->save();
    }

    public function applyUploadToEmployee(Employee $employee, UploadedFile $file): void
    {
        $stored = $this->photos->replace($employee->profile_photo_path, $file);
        $employee->forceFill(['profile_photo_path' => $stored])->save();
        $employee->user?->forceFill(['profile_photo_path' => $stored])->save();
    }

    public function applyUploadToUser(User $user, UploadedFile $file): void
    {
        $current = $user->employee?->profile_photo_path ?: $user->profile_photo_path;
        $stored = $this->photos->replace($current, $file);
        $user->forceFill(['profile_photo_path' => $stored])->save();
        $user->employee?->forceFill(['profile_photo_path' => $stored])->save();
    }

    public function removeFromEmployee(Employee $employee): void
    {
        $this->applyToEmployee($employee, null);
    }

    public function removeFromUser(User $user): void
    {
        $this->applyToUser($user, null);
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
        $this->photos->delete($current, $stored);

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
