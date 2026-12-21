<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\MobileApp\MobileAppVersionService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class PublishMobileAppRelease extends Command
{
    protected $signature = 'mobile-app:publish-release {--release-version=} {--build=} {--source=} {--expect-sha256=} {--expect-size=} {--force-update=0} {--dry-run}';

    protected $description = 'Canonicalize the SkillNexus APK on storage/app/public and align mobile_app_settings (maintenance-safe read paths).';

    public function handle(MobileAppVersionService $settings): int
    {
        $version = trim((string) $this->option('release-version'));
        $build = (int) $this->option('build');
        $source = trim((string) ($this->option('source') ?: ''));
        $expectSha = strtoupper(trim((string) ($this->option('expect-sha256') ?: '')));
        $expectSize = $this->option('expect-size');
        $expectSize = $expectSize !== null && $expectSize !== '' ? (int) $expectSize : null;
        $forceUpdate = filter_var($this->option('force-update'), FILTER_VALIDATE_BOOLEAN);
        $dryRun = (bool) $this->option('dry-run');

        if ($version === '' || $build < 1) {
            $this->error('Both --release-version and --build are required.');

            return self::FAILURE;
        }

        if ($forceUpdate) {
            $this->warn('force_update=true requested — refuse unless cutover is explicitly approved.');

            return self::FAILURE;
        }

        $resolvedSource = $source !== '' ? $source : $settings->resolveVerifiedApkSourcePath();
        if ($resolvedSource === null || ! is_file($resolvedSource)) {
            $this->error('No readable APK source found. Pass --source= or place the file on the server first.');

            return self::FAILURE;
        }

        $size = filesize($resolvedSource);
        $sha = strtoupper(hash_file('sha256', $resolvedSource) ?: '');

        $this->line('Source APK: '.$resolvedSource);
        $this->line('Size: '.$size);
        $this->line('SHA-256: '.$sha);

        if ($expectSha !== '' && $sha !== $expectSha) {
            $this->error('SHA-256 mismatch (expected '.$expectSha.')');

            return self::FAILURE;
        }

        if ($expectSize !== null && $size !== $expectSize) {
            $this->error('Size mismatch (expected '.$expectSize.')');

            return self::FAILURE;
        }

        $stored = $settings->storedApkAbsolutePath();
        $public = public_path(MobileAppVersionService::LATEST_APK_PUBLIC_PATH);
        $this->line('Canonical storage path: '.$stored);
        $this->line('Legacy public path: '.$public);

        if ($dryRun) {
            $this->info('Dry run OK — no changes written.');

            return self::SUCCESS;
        }

        $actor = User::query()->where('role', UserRole::Admin->value)->orderBy('id')->first();

        try {
            $settings->save([
                'latest_version' => $version,
                'latest_build' => $build,
                'force_update' => $forceUpdate,
                'update_message' => MobileAppVersionService::DEFAULT_MESSAGE,
            ], $actor, $resolvedSource);
        } catch (ValidationException $e) {
            $this->error('Validation failed: '.json_encode($e->errors(), JSON_THROW_ON_ERROR));

            return self::FAILURE;
        }

        $canonical = $settings->latestApkAbsolutePath();
        clearstatcache(true, $canonical);
        $this->info('Published APK at: '.$canonical.' ('.filesize($canonical).' bytes)');
        $this->info('GET /api/app-version now serves version='.$version.' build='.$build.' force_update=false');

        return self::SUCCESS;
    }
}