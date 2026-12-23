<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\User;
use App\Support\PublicStorage;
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
        return ['image/jpeg', 'image/png'];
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

        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($extension, ['jpg', 'jpeg', 'png'], true)) {
            $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
        }

        $path = 'employees/profile-photos/'.Str::uuid().'.'.$extension;
        $optimized = $this->optimize($file, $extension);
        Storage::disk('public')->put($path, $optimized);

        return $path;
    }

    public function replace(?string $oldPath, UploadedFile $file): string
    {
        $path = $this->store($file);
        $this->delete($oldPath, $path);

        return $path;
    }

    public function delete(?string $path, ?string $keep = null): void
    {
        if (! is_string($path) || $path === '' || $path === $keep) {
            return;
        }

        if (PublicStorage::isPublicPath($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function url(?string $path): ?string
    {
        return PublicStorage::url($path);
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
        return $this->url($employee?->profile_photo_path);
    }

    public function userUrl(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->url($user->employee?->profile_photo_path ?: $user->profile_photo_path);
    }

    public function assertValid(UploadedFile $file): void
    {
        $mime = (string) $file->getMimeType();
        $size = (int) $file->getSize();
        if (! in_array($mime, self::allowedMimes(), true)) {
            throw ValidationException::withMessages([
                'profile_photo' => 'Profile photo must be a JPG, JPEG, or PNG image.',
            ]);
        }
        if ($size > self::MAX_KILOBYTES * 1024) {
            throw ValidationException::withMessages([
                'profile_photo' => 'Profile photo must be 5 MB or smaller.',
            ]);
        }
        if (@getimagesize($file->getRealPath() ?: '') === false) {
            throw ValidationException::withMessages([
                'profile_photo' => 'The uploaded file is not a valid image.',
            ]);
        }
    }

    private function optimize(UploadedFile $file, string $extension): string
    {
        $source = $file->getRealPath();
        if ($source === false || ! function_exists('imagecreatetruecolor')) {
            return (string) file_get_contents($file->getRealPath() ?: $file->getPathname());
        }

        $image = $extension === 'png' ? @imagecreatefrompng($source) : @imagecreatefromjpeg($source);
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
