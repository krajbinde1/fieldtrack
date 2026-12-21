<?php

use App\Enums\UserRole;
use App\Filament\Pages\AppUpdateSettings;
use App\Models\MobileAppSetting;
use App\Models\User;
use App\Services\MobileApp\MobileAppVersionService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

afterEach(function () {
    forgetLatestApkFixture();
    config([
        'mobile_app.expected_apk_sha256' => '',
        'mobile_app.expected_apk_size' => 0,
    ]);
});

function seedLatestApkFixture(?string $contents = null): string
{
    $destination = app(MobileAppVersionService::class)->storedApkAbsolutePath();
    $directory = dirname($destination);
    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    file_put_contents($destination, $contents ?? str_repeat('A', 2048));

    return $destination;
}

function forgetLatestApkFixture(): void
{
    $service = app(MobileAppVersionService::class);
    foreach ([
        $service->storedApkAbsolutePath(),
        $service->storedApkAbsolutePath().'.uploading',
        public_path(MobileAppVersionService::LATEST_APK_PUBLIC_PATH),
    ] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

it('returns the public mobile app version payload from config when no settings row exists', function () {
    config([
        'app.url' => 'https://skillnexus.codevizor.com',
        'mobile_app.latest_version' => '1.0.4',
        'mobile_app.latest_build' => 5,
        'mobile_app.apk_url' => 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk',
        'mobile_app.force_update' => false,
        'mobile_app.message' => 'A new version of SkillNexus is available. Please update to continue.',
    ]);

    expect(MobileAppSetting::query()->count())->toBe(0);

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('latest_version', '1.0.4')
        ->assertJsonPath('latest_build', 5)
        ->assertJsonPath('apk_url', 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk')
        ->assertJsonPath('force_update', false)
        ->assertJsonPath('message', 'A new version of SkillNexus is available. Please update to continue.');
});

it('does not require authentication', function () {
    $this->getJson('/api/app-version')->assertOk();
});

it('prefers database settings over config once a row exists', function () {
    config([
        'mobile_app.latest_version' => '1.0.0',
        'mobile_app.latest_build' => 2,
        'mobile_app.apk_url' => 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk',
        'mobile_app.force_update' => false,
        'mobile_app.message' => 'config fallback',
    ]);

    MobileAppSetting::query()->create([
        'latest_version' => '1.0.5',
        'latest_build' => 6,
        'force_update' => true,
        'apk_url' => 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk',
        'update_message' => 'A new version of SkillNexus is available. Please update to continue.',
    ]);

    $this->getJson('/api/app-version')
        ->assertOk()
        ->assertJsonPath('latest_version', '1.0.5')
        ->assertJsonPath('latest_build', 6)
        ->assertJsonPath('apk_url', 'https://skillnexus.codevizor.com/apk/paramfieldtrack-latest.apk')
        ->assertJsonPath('force_update', true)
        ->assertJsonPath('message', 'A new version of SkillNexus is available. Please update to continue.');
});

it('updates the single settings row instead of inserting duplicates', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);
    seedLatestApkFixture();

    $service = app(MobileAppVersionService::class);

    $service->save([
        'latest_version' => '1.0.5',
        'latest_build' => 6,
        'force_update' => true,
        'update_message' => 'Update available.',
    ], $admin);

    $service->save([
        'latest_version' => '1.0.6',
        'latest_build' => 7,
        'force_update' => false,
        'update_message' => 'Please update.',
    ], $admin);

    expect(MobileAppSetting::query()->count())->toBe(1)
        ->and(MobileAppSetting::query()->first()?->latest_build)->toBe(7)
        ->and(MobileAppSetting::query()->first()?->force_update)->toBeFalse()
        ->and(MobileAppSetting::query()->first()?->apk_url)->toBe(MobileAppVersionService::DEFAULT_APK_URL)
        ->and(MobileAppSetting::query()->first()?->updated_by)->toBe($admin->id);
});

it('does not allow latest build to be lowered', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);
    seedLatestApkFixture();

    MobileAppSetting::query()->create([
        'latest_version' => '1.0.5',
        'latest_build' => 6,
        'force_update' => true,
        'apk_url' => MobileAppVersionService::DEFAULT_APK_URL,
        'update_message' => 'Please update.',
        'updated_by' => $admin->id,
    ]);

    expect(fn () => app(MobileAppVersionService::class)->save([
        'latest_version' => '1.0.4',
        'latest_build' => 5,
        'force_update' => true,
        'update_message' => 'Please update.',
    ], $admin))->toThrow(ValidationException::class);

    expect(MobileAppSetting::query()->first()?->latest_build)->toBe(6);
});

it('refuses to publish update settings when the apk file is missing', function () {
    forgetLatestApkFixture();

    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    expect(fn () => app(MobileAppVersionService::class)->save([
        'latest_version' => '1.0.5',
        'latest_build' => 6,
        'force_update' => true,
        'update_message' => 'Please update.',
    ], $admin))->toThrow(ValidationException::class);

    expect(MobileAppSetting::query()->count())->toBe(0);
});

it('stores the uploaded apk on the public disk, replaces the previous file, and serves it at the fixed url', function () {
    forgetLatestApkFixture();

    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    $first = sys_get_temp_dir().DIRECTORY_SEPARATOR.'paramfieldtrack-upload-'.uniqid().'.apk';
    $second = sys_get_temp_dir().DIRECTORY_SEPARATOR.'paramfieldtrack-upload-'.uniqid().'.apk';
    file_put_contents($first, str_repeat('A', 2048));
    file_put_contents($second, str_repeat('B', 4096));

    $destination = app(MobileAppVersionService::class)->storedApkAbsolutePath();

    try {
        $saved = app(MobileAppVersionService::class)->save([
            'latest_version' => '1.0.5',
            'latest_build' => 6,
            'force_update' => true,
            'update_message' => 'Please update.',
        ], $admin, $first);

        $publicPath = public_path(MobileAppVersionService::LATEST_APK_PUBLIC_PATH);

        expect($saved->apk_url)->toBe(MobileAppVersionService::DEFAULT_APK_URL)
            ->and(is_file($destination))->toBeTrue()
            ->and(filesize($destination))->toBe(2048)
            ->and(is_file($publicPath))->toBeTrue()
            ->and(file_get_contents($publicPath))->toBe(str_repeat('A', 2048));

        $this->get('/apk/paramfieldtrack-latest.apk')
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.android.package-archive')
            ->assertHeader('content-disposition', 'attachment; filename="paramfieldtrack-latest.apk"');

        app(MobileAppVersionService::class)->save([
            'latest_version' => '1.0.6',
            'latest_build' => 7,
            'force_update' => false,
            'update_message' => 'Please update.',
        ], $admin, $second);

        expect(filesize($destination))->toBe(4096)
            ->and(file_get_contents($destination))->toBe(str_repeat('B', 4096));

        $this->get('/apk/paramfieldtrack-latest.apk')->assertOk();
    } finally {
        @unlink($first);
        @unlink($second);
        forgetLatestApkFixture();
    }
});

it('keeps update checks and the apk download open while every other request is in maintenance', function () {
    seedLatestApkFixture();
    MobileAppSetting::query()->create([
        'latest_version' => '1.0.13',
        'latest_build' => 22,
        'force_update' => true,
        'apk_url' => MobileAppVersionService::DEFAULT_APK_URL,
        'update_message' => 'Please update.',
    ]);

    $this->artisan('down')->assertSuccessful();

    try {
        $this->getJson('/api/app-version')
            ->assertOk()
            ->assertJsonPath('latest_build', 22)
            ->assertJsonPath('force_update', true)
            ->assertJsonPath('apk_url', MobileAppVersionService::DEFAULT_APK_URL);

        $this->get('/apk/paramfieldtrack-latest.apk')->assertOk();

        $this->postJson('/api/login', [
            'login_id' => 'anyone',
            'password' => 'irrelevant',
        ])->assertStatus(503);
        $this->getJson('/api/dashboard')->assertStatus(503);
        $this->postJson('/api/attendance/punch-in')->assertStatus(503);
        $this->postJson('/api/employee/route-points/batch')->assertStatus(503);
        $this->postJson('/api/expenses')->assertStatus(503);
        $this->get('/admin')->assertStatus(503);
    } finally {
        $this->artisan('up');
    }
});

it('returns 404 for the apk download when no file has been uploaded', function () {
    forgetLatestApkFixture();

    $this->get('/apk/paramfieldtrack-latest.apk')->assertNotFound();
});

it('does not serve a stale canonical apk when release sha is pinned', function () {
    forgetLatestApkFixture();

    $service = app(MobileAppVersionService::class);
    $storage = $service->storedApkAbsolutePath();
    $public = public_path(MobileAppVersionService::LATEST_APK_PUBLIC_PATH);
    $good = str_repeat('N', 4096);

    foreach ([dirname($storage), dirname($public)] as $directory) {
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
    }

    file_put_contents($storage, str_repeat('O', 4096));
    file_put_contents($public, $good);

    config([
        'mobile_app.expected_apk_sha256' => strtoupper(hash('sha256', $good)),
        'mobile_app.expected_apk_size' => 4096,
    ]);

    expect($service->resolveVerifiedApkSourcePath())->toBe($public);
    $this->get('/apk/paramfieldtrack-latest.apk')->assertNotFound();

    $service->storeLatestApk($public);

    expect($service->isVerifiedReleaseApk($storage))->toBeTrue();
    $this->get('/apk/paramfieldtrack-latest.apk')->assertOk();
});

it('publishes the release via artisan with force_update disabled', function () {
    forgetLatestApkFixture();

    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    $source = sys_get_temp_dir().DIRECTORY_SEPARATOR.'paramfieldtrack-cli-'.uniqid().'.apk';
    file_put_contents($source, str_repeat('P', 4096));

    try {
        $this->artisan('mobile-app:publish-release', [
            '--release-version' => '1.0.13',
            '--build' => '22',
            '--source' => $source,
            '--force-update' => '0',
        ])->assertSuccessful();

        $destination = app(MobileAppVersionService::class)->storedApkAbsolutePath();
        expect(filesize($destination))->toBe(4096)
            ->and(MobileAppSetting::query()->first()?->latest_version)->toBe('1.0.13')
            ->and(MobileAppSetting::query()->first()?->latest_build)->toBe(22)
            ->and(MobileAppSetting::query()->first()?->force_update)->toBeFalse()
            ->and(MobileAppSetting::query()->first()?->updated_by)->toBe($admin->id);

        $this->getJson('/api/app-version')
            ->assertJsonPath('latest_version', '1.0.13')
            ->assertJsonPath('latest_build', 22)
            ->assertJsonPath('force_update', false);
    } finally {
        @unlink($source);
        forgetLatestApkFixture();
    }
});

it('publishes a new apk through filament even when an older release sha is pinned in config', function () {
    forgetLatestApkFixture();

    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    $oldApk = str_repeat('O', 4096);
    $newApk = str_repeat('N', 8192);
    seedLatestApkFixture($oldApk);

    config([
        'mobile_app.expected_apk_sha256' => strtoupper(hash('sha256', $oldApk)),
        'mobile_app.expected_apk_size' => 4096,
    ]);

    MobileAppSetting::query()->create([
        'latest_version' => '1.0.13',
        'latest_build' => 22,
        'force_update' => false,
        'apk_url' => MobileAppVersionService::DEFAULT_APK_URL,
        'published_apk_sha256' => strtoupper(hash('sha256', $oldApk)),
        'published_apk_size' => 4096,
        'update_message' => 'Please update.',
        'updated_by' => $admin->id,
    ]);

    Storage::disk('public')->makeDirectory('apk-uploads');
    Storage::disk('public')->put('apk-uploads/paramfieldtrack-1.0.14.apk', $newApk);

    Livewire::actingAs($admin)
        ->test(AppUpdateSettings::class)
        ->set('data.latest_version', '1.0.14')
        ->set('data.latest_build', 23)
        ->set('data.force_update', true)
        ->set('data.update_message', 'Mandatory route tracking fix.')
        ->set('data.apk_file', ['apk-uploads/paramfieldtrack-1.0.14.apk'])
        ->call('save')
        ->assertHasNoErrors();

    $destination = app(MobileAppVersionService::class)->storedApkAbsolutePath();
    $newSha = strtoupper(hash('sha256', $newApk));

    expect(file_get_contents($destination))->toBe($newApk)
        ->and(MobileAppSetting::query()->first()?->latest_version)->toBe('1.0.14')
        ->and(MobileAppSetting::query()->first()?->latest_build)->toBe(23)
        ->and(MobileAppSetting::query()->first()?->force_update)->toBeTrue()
        ->and(MobileAppSetting::query()->first()?->published_apk_sha256)->toBe($newSha)
        ->and(MobileAppSetting::query()->first()?->published_apk_size)->toBe(8192);

    $this->getJson('/api/app-version')
        ->assertJsonPath('latest_version', '1.0.14')
        ->assertJsonPath('latest_build', 23)
        ->assertJsonPath('force_update', true);
});

it('restores the previous apk when database save fails after upload', function () {
    forgetLatestApkFixture();

    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    $oldApk = str_repeat('O', 4096);
    $newApk = str_repeat('N', 8192);
    seedLatestApkFixture($oldApk);

    MobileAppSetting::query()->create([
        'latest_version' => '1.0.13',
        'latest_build' => 22,
        'force_update' => false,
        'apk_url' => MobileAppVersionService::DEFAULT_APK_URL,
        'published_apk_sha256' => strtoupper(hash('sha256', $oldApk)),
        'published_apk_size' => 4096,
        'update_message' => 'Please update.',
        'updated_by' => $admin->id,
    ]);

    $upload = sys_get_temp_dir().DIRECTORY_SEPARATOR.'paramfieldtrack-rollback-'.uniqid().'.apk';
    file_put_contents($upload, $newApk);

    $destination = app(MobileAppVersionService::class)->storedApkAbsolutePath();

    try {
        expect(fn () => app(MobileAppVersionService::class)->save([
            'latest_version' => '1.0.12',
            'latest_build' => 21,
            'force_update' => true,
            'update_message' => 'Invalid rollback.',
        ], $admin, $upload))->toThrow(ValidationException::class);

        expect(file_get_contents($destination))->toBe($oldApk)
            ->and(MobileAppSetting::query()->first()?->latest_build)->toBe(22)
            ->and(MobileAppSetting::query()->first()?->force_update)->toBeFalse();
    } finally {
        @unlink($upload);
        forgetLatestApkFixture();
    }
});

it('allows only admin users to open app update settings', function () {
    $admin = User::factory()->create([
        'role' => UserRole::Admin->value,
    ]);

    $director = User::factory()->create([
        'role' => UserRole::Director->value,
    ]);

    $manager = User::factory()->create([
        'role' => UserRole::CenterManager->value,
    ]);

    Livewire::actingAs($admin)
        ->test(AppUpdateSettings::class)
        ->assertSuccessful();

    Livewire::actingAs($director)
        ->test(AppUpdateSettings::class)
        ->assertForbidden();

    Livewire::actingAs($manager)
        ->test(AppUpdateSettings::class)
        ->assertForbidden();
});
