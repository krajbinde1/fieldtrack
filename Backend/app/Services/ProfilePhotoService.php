<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use App\Support\PublicStorage;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProfilePhotoService
{
    public const MAX_KILOBYTES = 5120;

    /**
     * @return list<string>
     */
    public static function allowedMimes(): array
    {
        return ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    }

    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return ['jpg', 'jpeg', 'png', 'webp'];
    }

    public function storeFromPublicPath(string $path): string
    {
        $relative = PublicStorage::relativePath($path) ?? $path;
        $absolute = Storage::disk('public')->path($relative);
        if (! is_file($absolute)) {
            throw ValidationException::withMessages([
                'profile_photo' => 'The uploaded profile photo could not be read.',
            ]);
        }

        $file = new UploadedFile($absolute, basename($relative), mime_content_type($absolute) ?: null, null, true);

        return $this->store($file);
    }

    public function store(UploadedFile $file): string
    {
        $this->assertValid($file);

        $sourceMime = $this->detectedMime($file);
        $extension = $sourceMime === 'image/png' ? 'png' : 'jpg';
        $path = 'employees/profile-photos/'.Str::uuid().'.'.$extension;
        $optimized = $this->optimize($file, $sourceMime, $extension);
        Storage::disk('public')->put($path, $optimized);

        return $path;
    }

    public function replace(?string $oldPath, UploadedFile $file): string
    {
        $path = $this->store($file);
        $this->deleteIfUnused($oldPath, $path);

        return $path;
    }

    public function delete(?string $path, ?string $keep = null): void
    {
        $this->deleteIfUnused($path, $keep);
    }

    public function deleteIfUnused(?string $path, ?string $keep = null): void
    {
        if (! is_string($path) || $path === '' || $path === $keep) {
            return;
        }

        $relative = PublicStorage::relativePath($path) ?? $path;
        if (! PublicStorage::isPublicPath($relative)) {
            return;
        }

        $stillUsed = User::query()->where('profile_photo_path', $relative)->exists()
            || Employee::query()->where('profile_photo_path', $relative)->exists();
        if ($stillUsed) {
            return;
        }

        Storage::disk('public')->delete($relative);
    }

    public function url(?string $path): ?string
    {
        return PublicStorage::url($path);
    }

    public function versionedUrl(?string $path, mixed $version = null): ?string
    {
        $url = $this->url($path);
        if ($url === null) {
            return null;
        }

        $stamp = $version instanceof DateTimeInterface
            ? $version->getTimestamp()
            : (is_numeric($version) ? (int) $version : time());

        return $url.(str_contains($url, '?') ? '&' : '?').'v='.$stamp;
    }

    public function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $letters = '';
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
            if (mb_strlen($letters) === 2) {
                break;
            }
        }

        return $letters !== '' ? $letters : 'U';
    }

    public function employeeUrl(?Employee $employee): ?string
    {
        if ($employee === null) {
            return null;
        }

        $employee->loadMissing('user');
        $path = $employee->profile_photo_path ?: $employee->user?->profile_photo_path;

        return $this->versionedUrl($path, $employee->updated_at ?? $employee->user?->updated_at);
    }

    public function userUrl(?User $user): ?string
    {
        return $this->userPhotoUrl($user);
    }

    public function userPhotoUrl(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $user->loadMissing('employee');
        $path = $user->employee?->profile_photo_path ?: $user->profile_photo_path;
        $stamp = $user->employee?->updated_at ?? $user->updated_at;

        return $this->versionedUrl($path, $stamp);
    }

    public function assertValid(UploadedFile $file): void
    {
        $size = (int) $file->getSize();
        if ($size > self::MAX_KILOBYTES * 1024) {
            throw ValidationException::withMessages([
                'photo' => 'Profile photo must be 5 MB or smaller.',
                'profile_photo' => 'Profile photo must be 5 MB or smaller.',
            ]);
        }

        $realPath = $file->getRealPath() ?: '';
        $info = $realPath !== '' ? @getimagesize($realPath) : false;
        if ($info === false) {
            throw ValidationException::withMessages([
                'photo' => 'The uploaded file is not a valid image.',
                'profile_photo' => 'The uploaded file is not a valid image.',
            ]);
        }

        $mime = $this->detectedMime($file);
        if (! in_array($mime, self::allowedMimes(), true)) {
            throw ValidationException::withMessages([
                'photo' => 'Profile photo must be a JPG, JPEG, PNG, or WEBP image.',
                'profile_photo' => 'Profile photo must be a JPG, JPEG, PNG, or WEBP image.',
            ]);
        }
    }

    private function detectedMime(UploadedFile $file): string
    {
        $realPath = $file->getRealPath() ?: '';
        $info = $realPath !== '' ? @getimagesize($realPath) : false;
        $fromImage = is_array($info) ? (string) ($info['mime'] ?? '') : '';
        if ($fromImage !== '') {
            return strtolower($fromImage);
        }

        return strtolower((string) $file->getMimeType());
    }

    private function optimize(UploadedFile $file, string $sourceMime, string $extension): string
    {
        $source = $file->getRealPath();
        if ($source === false || ! function_exists('imagecreatetruecolor')) {
            return (string) file_get_contents($file->getRealPath() ?: $file->getPathname());
        }

        $image = match ($sourceMime) {
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => @imagecreatefromjpeg($source),
        };
        if ($image === false) {
            return (string) file_get_contents($source);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);
        $srcX = (int) (($width - $side) / 2);
        $srcY = (int) (($height - $side) / 2);
        $target = 512;
        $canvas = imagecreatetruecolor($target, $target);
        if ($extension === 'png') {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
        }
        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $target, $target, $side, $side);

        ob_start();
        if ($extension === 'png') {
            imagepng($canvas, null, 6);
        } else {
            imagejpeg($canvas, null, 86);
        }
        $binary = (string) ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);

        return $binary !== '' ? $binary : (string) file_get_contents($source);
    }
}
