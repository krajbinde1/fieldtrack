<?php

namespace App\Services\MobileApp;

use App\Models\MobileAppSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class MobileAppVersionService
{
    public const LATEST_APK_PUBLIC_PATH = 'apk/skillnexus-latest.apk';

    public const LEGACY_APK_PUBLIC_PATH = 'apk/paramfieldtrack-latest.apk';

    public const DEFAULT_APK_URL = 'https://skillnexus.codevizor.com/apk/skillnexus-latest.apk';

    public const DEFAULT_MESSAGE = 'A new version of SkillNexus is available. Please update to continue.';

    /**
     * @return array{
     *     latest_version: string,
     *     latest_build: int,
     *     apk_url: string,
     *     force_update: bool,
     *     message: string,
     *     source: 'database'|'config',
     *     updated_at: ?string,
     *     updated_by_name: ?string,
     *     apk_file_ready: bool
     * }
     */
    public function current(): array
    {
        $row = $this->activeRecord();

        if ($row !== null) {
            return $this->fromModel($row);
        }

        return $this->fromConfig();
    }

    public function defaultApkUrl(): string
    {
        return self::DEFAULT_APK_URL;
    }

    public function storedApkAbsolutePath(): string
    {
        return Storage::disk('public')->path(self::LATEST_APK_PUBLIC_PATH);
    }

    /**
     * Canonical release path only (storage/app/public). Never a stale alternate path.
     */
    public function latestApkAbsolutePath(): string
    {
        foreach ($this->readableApkCandidates() as $path) {
            if ($this->isReadyApk($path)) {
                return $path;
            }
        }

        return $this->storedApkAbsolutePath();
    }

    /**
     * @return list<string>
     */
    public function readableApkCandidates(): array
    {
        return [
            $this->storedApkAbsolutePath(),
            Storage::disk('public')->path(self::LEGACY_APK_PUBLIC_PATH),
            public_path(self::LATEST_APK_PUBLIC_PATH),
            public_path(self::LEGACY_APK_PUBLIC_PATH),
        ];
    }

    public function apkFileReady(): bool
    {
        return $this->isVerifiedReleaseApk($this->latestApkAbsolutePath());
    }

    /**
     * @return array{sha256: string, size: int}
     */
    public function canonicalApkFingerprint(): array
    {
        $path = $this->latestApkAbsolutePath();
        if (! $this->isReadyApk($path)) {
            throw ValidationException::withMessages([
                'apk_file' => 'The canonical APK is missing on the server.',
            ]);
        }

        return [
            'sha256' => strtoupper(hash_file('sha256', $path) ?: ''),
            'size' => (int) filesize($path),
        ];
    }

    /**
     * Deterministic search order for a verified source file to publish onto storage.
     *
     * @return list<string>
     */
    public function releaseSourceSearchPaths(): array
    {
        return [
            public_path(self::LATEST_APK_PUBLIC_PATH),
            $this->storedApkAbsolutePath(),
            public_path(self::LEGACY_APK_PUBLIC_PATH),
            Storage::disk('public')->path(self::LEGACY_APK_PUBLIC_PATH),
        ];
    }

    public function resolveVerifiedApkSourcePath(): ?string
    {
        foreach ($this->releaseSourceSearchPaths() as $path) {
            if ($this->isVerifiedReleaseApk($path)) {
                return $path;
            }
        }

        return null;
    }

    public function isVerifiedReleaseApk(string $path): bool
    {
        if (! $this->isReadyApk($path)) {
            return false;
        }

        $row = $this->activeRecord();
        if ($row !== null && filled($row->published_apk_sha256)) {
            return $this->fileMatchesFingerprint(
                $path,
                strtoupper((string) $row->published_apk_sha256),
                $row->published_apk_size !== null ? (int) $row->published_apk_size : null,
            );
        }

        $expectedSha = $this->expectedReleaseSha256();
        if ($expectedSha === null) {
            return true;
        }

        return $this->fileMatchesFingerprint(
            $path,
            $expectedSha,
            $this->expectedReleaseSize(),
        );
    }

    /**
     * Copy an uploaded APK onto the public disk and return the download URL.
     * Hostinger cannot rely on storage:link or static .apk files in public/.
     *
     * @return array{sha256: string, size: int}
     */
    public function storeLatestApk(string $sourcePath, bool $enforceEnvironmentPin = false): array
    {
        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw ValidationException::withMessages([
                'apk_file' => 'The uploaded APK could not be read.',
            ]);
        }

        $extension = strtolower((string) pathinfo($sourcePath, PATHINFO_EXTENSION));
        if ($extension !== '' && $extension !== 'apk') {
            throw ValidationException::withMessages([
                'apk_file' => 'Only .apk files can be uploaded.',
            ]);
        }

        clearstatcache(true, $sourcePath);
        if (filesize($sourcePath) <= 1024) {
            throw ValidationException::withMessages([
                'apk_file' => 'The uploaded APK is missing or too small to publish.',
            ]);
        }

        $sourceSha = strtoupper(hash_file('sha256', $sourcePath) ?: '');
        $sourceSize = (int) filesize($sourcePath);

        if ($enforceEnvironmentPin && $this->expectedReleaseSha256() !== null) {
            if (! $this->fileMatchesFingerprint($sourcePath, $this->expectedReleaseSha256(), $this->expectedReleaseSize())) {
                throw ValidationException::withMessages([
                    'apk_file' => 'The APK does not match the expected release SHA-256 or size for this environment.',
                ]);
            }
        }

        $destination = $this->storedApkAbsolutePath();
        $directory = dirname($destination);
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw ValidationException::withMessages([
                'apk_file' => 'Unable to create the APK storage directory.',
            ]);
        }

        $temporary = $destination.'.uploading';
        if (! copy($sourcePath, $temporary)) {
            @unlink($temporary);
            throw ValidationException::withMessages([
                'apk_file' => 'Unable to store the APK on the server.',
            ]);
        }

        clearstatcache(true, $temporary);
        $temporarySha = strtoupper(hash_file('sha256', $temporary) ?: '');
        if ($temporarySha !== $sourceSha || (int) filesize($temporary) !== $sourceSize) {
            @unlink($temporary);
            throw ValidationException::withMessages([
                'apk_file' => 'The APK could not be copied intact onto the server.',
            ]);
        }

        if (is_file($destination) && ! @unlink($destination)) {
            @unlink($temporary);
            throw ValidationException::withMessages([
                'apk_file' => 'Unable to replace the previous APK on the server.',
            ]);
        }

        if (! @rename($temporary, $destination)) {
            if (! copy($temporary, $destination)) {
                @unlink($temporary);
                throw ValidationException::withMessages([
                    'apk_file' => 'Unable to store the APK on the server.',
                ]);
            }
            @unlink($temporary);
        }

        @chmod($destination, 0644);
        clearstatcache(true, $destination);

        if (! $this->fileMatchesFingerprint($destination, $sourceSha, $sourceSize)) {
            @unlink($destination);
            throw ValidationException::withMessages([
                'apk_file' => 'The APK was saved but failed integrity verification.',
            ]);
        }

        $this->mirrorCanonicalToPublicPath();

        return [
            'sha256' => $sourceSha,
            'size' => $sourceSize,
        ];
    }

    /**
     * @param  array{
     *     latest_version: string,
     *     latest_build: int|string,
     *     force_update: bool,
     *     apk_url?: string,
     *     update_message?: ?string
     * }  $data
     */
    public function save(array $data, ?User $actor = null, ?string $uploadedApkPath = null): MobileAppSetting
    {
        $latestVersion = trim((string) ($data['latest_version'] ?? ''));
        $latestBuild = (int) ($data['latest_build'] ?? 0);
        $forceUpdate = (bool) ($data['force_update'] ?? false);
        $updateMessage = trim((string) ($data['update_message'] ?? ''));

        $apkUrl = $this->defaultApkUrl();
        $this->assertValidPayload($latestVersion, $latestBuild, $apkUrl);

        $publishedFingerprint = null;
        $backupPath = null;

        try {
            if ($uploadedApkPath !== null && $uploadedApkPath !== '') {
                $backupPath = $this->backupCanonicalApk();
                $publishedFingerprint = $this->storeLatestApk($uploadedApkPath, false);
            } elseif (! $this->apkFileReady()) {
                throw ValidationException::withMessages([
                    'apk_file' => 'Upload a valid APK before saving. The file is not available at /apk/skillnexus-latest.apk.',
                ]);
            }

            if ($publishedFingerprint === null) {
                $publishedFingerprint = $this->canonicalApkFingerprint();
            }

            return DB::transaction(function () use (
                $latestVersion,
                $latestBuild,
                $apkUrl,
                $forceUpdate,
                $updateMessage,
                $actor,
                $publishedFingerprint,
            ): MobileAppSetting {
                $actorId = $actor?->id;
                $row = MobileAppSetting::query()->lockForUpdate()->orderBy('id')->first();
                $currentBuild = $row?->latest_build ?? $this->fromConfig()['latest_build'];

                if ($latestBuild < $currentBuild) {
                    throw ValidationException::withMessages([
                        'latest_build' => "Latest Build cannot be lower than the currently published build ({$currentBuild}). Lowering it can skip required updates.",
                    ]);
                }

                if ($row === null) {
                    $row = new MobileAppSetting;
                }

                $row->latest_version = $latestVersion;
                $row->latest_build = $latestBuild;
                $row->force_update = $forceUpdate;
                $row->apk_url = $apkUrl;
                $row->published_apk_sha256 = $publishedFingerprint['sha256'];
                $row->published_apk_size = $publishedFingerprint['size'];
                $row->update_message = $updateMessage !== '' ? $updateMessage : null;
                $row->updated_by = $actorId;
                $row->save();

                return $row->refresh()->load('updatedByUser');
            });
        } catch (\Throwable $exception) {
            if ($backupPath !== null) {
                $this->restoreCanonicalApkFromBackup($backupPath);
            }

            throw $exception;
        } finally {
            if ($backupPath !== null && is_file($backupPath)) {
                @unlink($backupPath);
            }
        }
    }

    public function activeRecord(): ?MobileAppSetting
    {
        return MobileAppSetting::query()
            ->with('updatedByUser')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{
     *     latest_version: string,
     *     latest_build: int,
     *     apk_url: string,
     *     force_update: bool,
     *     message: string,
     *     source: 'database',
     *     updated_at: ?string,
     *     updated_by_name: ?string,
     *     apk_file_ready: bool
     * }
     */
    private function fromModel(MobileAppSetting $row): array
    {
        $message = trim((string) $row->update_message);
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }

        return [
            'latest_version' => (string) $row->latest_version,
            'latest_build' => (int) $row->latest_build,
            'apk_url' => $this->defaultApkUrl(),
            'force_update' => (bool) $row->force_update,
            'message' => $message,
            'source' => 'database',
            'updated_at' => $row->updated_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            'updated_by_name' => $row->updatedByUser?->name,
            'apk_file_ready' => $this->apkFileReady(),
        ];
    }

    /**
     * @return array{
     *     latest_version: string,
     *     latest_build: int,
     *     apk_url: string,
     *     force_update: bool,
     *     message: string,
     *     source: 'config',
     *     updated_at: null,
     *     updated_by_name: null,
     *     apk_file_ready: bool
     * }
     */
    private function fromConfig(): array
    {
        $message = trim((string) config('mobile_app.message', self::DEFAULT_MESSAGE));
        if ($message === '') {
            $message = self::DEFAULT_MESSAGE;
        }

        return [
            'latest_version' => (string) config('mobile_app.latest_version', '1.0.4'),
            'latest_build' => (int) config('mobile_app.latest_build', 5),
            'apk_url' => $this->defaultApkUrl(),
            'force_update' => (bool) config('mobile_app.force_update', false),
            'message' => $message,
            'source' => 'config',
            'updated_at' => null,
            'updated_by_name' => null,
            'apk_file_ready' => $this->apkFileReady(),
        ];
    }

    private function assertValidPayload(string $latestVersion, int $latestBuild, string $apkUrl): void
    {
        $errors = [];

        if ($latestVersion === '') {
            $errors['latest_version'] = 'Latest Version is required.';
        }

        if ($latestBuild < 1) {
            $errors['latest_build'] = 'Latest Build must be a positive integer.';
        }

        $https = preg_match('/^https:\/\//i', $apkUrl) === 1;
        $httpLocal = app()->environment(['local', 'testing']) && preg_match('/^http:\/\//i', $apkUrl) === 1;

        if ($apkUrl === '' || (! $https && ! $httpLocal) || filter_var($apkUrl, FILTER_VALIDATE_URL) === false) {
            $errors['apk_url'] = 'APK URL must be a valid HTTPS URL.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function expectedReleaseSha256(): ?string
    {
        $value = strtoupper(trim((string) config('mobile_app.expected_apk_sha256', '')));

        return $value !== '' ? $value : null;
    }

    private function expectedReleaseSize(): ?int
    {
        $size = (int) config('mobile_app.expected_apk_size', 0);

        return $size > 0 ? $size : null;
    }

    private function isReadyApk(string $path): bool
    {
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            return false;
        }

        clearstatcache(true, $path);

        return filesize($path) > 1024;
    }

    private function fileMatchesFingerprint(string $path, string $expectedSha, ?int $expectedSize): bool
    {
        if (! $this->isReadyApk($path)) {
            return false;
        }

        $actualSha = strtoupper(hash_file('sha256', $path) ?: '');
        if ($actualSha !== strtoupper($expectedSha)) {
            return false;
        }

        if ($expectedSize !== null && (int) filesize($path) !== $expectedSize) {
            return false;
        }

        return true;
    }

    private function backupCanonicalApk(): ?string
    {
        $destination = $this->latestApkAbsolutePath();
        if (! is_file($destination)) {
            return null;
        }

        $backup = $destination.'.backup';
        if (is_file($backup)) {
            @unlink($backup);
        }

        if (! copy($destination, $backup)) {
            throw ValidationException::withMessages([
                'apk_file' => 'Unable to back up the previous APK before replacing it.',
            ]);
        }

        return $backup;
    }

    private function restoreCanonicalApkFromBackup(?string $backupPath): void
    {
        if ($backupPath === null || ! is_file($backupPath)) {
            return;
        }

        $destination = $this->storedApkAbsolutePath();
        $directory = dirname($destination);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        copy($backupPath, $destination);
        @chmod($destination, 0644);
        $this->mirrorCanonicalToPublicPath();
    }

    private function mirrorCanonicalToPublicPath(): void
    {
        $canonical = $this->storedApkAbsolutePath();
        if (! is_file($canonical)) {
            return;
        }

        foreach ([self::LATEST_APK_PUBLIC_PATH, self::LEGACY_APK_PUBLIC_PATH] as $relative) {
            $public = public_path($relative);
            $directory = dirname($public);
            if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
                continue;
            }

            $temporary = $public.'.uploading';
            if (! copy($canonical, $temporary)) {
                @unlink($temporary);
                continue;
            }

            if (is_file($public)) {
                @unlink($public);
            }

            if (! @rename($temporary, $public)) {
                copy($temporary, $public);
                @unlink($temporary);
            }

            @chmod($public, 0644);
        }
    }
}