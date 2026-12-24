<?php

use App\Enums\UserRole;
use App\Models\User;
use App\Services\ProfilePhotoPersister;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('public');
});

function profilePhotoRoles(array $org): array
{
    $coordinator = User::query()->create([
        'name' => 'Coordinator User',
        'email' => 'coord-photo-'.uniqid().'@test.local',
        'login_id' => 'coordphoto'.substr(uniqid(), -4),
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);

    $qa = User::query()->create([
        'name' => 'QA Photo',
        'email' => 'qa-photo-'.uniqid().'@test.local',
        'login_id' => 'qaphoto'.substr(uniqid(), -4),
        'password' => Hash::make('QaTeam@123'),
        'role' => UserRole::QaTeam->value,
        'is_active' => true,
    ]);
    $qa->qaCenters()->attach($org['centerA']->id);

    $finance = User::query()->create([
        'name' => 'Finance Photo',
        'email' => 'finance-photo-'.uniqid().'@test.local',
        'login_id' => 'finphoto'.substr(uniqid(), -4),
        'password' => Hash::make('Finance@123'),
        'role' => UserRole::FinanceTeam->value,
        'is_active' => true,
    ]);

    return [
        'admin' => $org['admin'],
        'director' => $org['director'],
        'center_coordinator' => $coordinator,
        'center_manager' => $org['centerManager'],
        'qa_team' => $qa,
        'finance_team' => $finance,
        'employee' => $org['userA'],
    ];
}

function realWebpUpload(string $name = 'avatar.webp'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'webp');
    $image = imagecreatetruecolor(120, 80);
    imagewebp($image, $path);
    imagedestroy($image);

    return new UploadedFile($path, $name, 'image/webp', null, true);
}

it('uploads a profile photo for every mobile login role', function () {
    $org = seedOrg();

    foreach (profilePhotoRoles($org) as $role => $user) {
        Sanctum::actingAs($user);
        $response = $this->post('/api/profile-photo', [
            'photo' => UploadedFile::fake()->image($role.'.jpg', 640, 480),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.role', $user->role)
            ->assertJsonPath('user.id', $user->id);

        expect($response->json('profile_photo_url'))->toBeString()->not->toBeEmpty()
            ->and($user->fresh()->profile_photo_path)->not->toBeNull();

        Storage::disk('public')->assertExists($user->fresh()->profile_photo_path);

        if ($user->employee_id) {
            expect($user->fresh()->employee->profile_photo_path)->toBe($user->fresh()->profile_photo_path)
                ->and($response->json('employee.profile_photo_url'))->toBeString()->not->toBeEmpty();
        }
    }
});

it('retrieves replaces and removes the authenticated user profile photo', function () {
    $org = seedOrg();
    Sanctum::actingAs($org['userA']);

    $this->getJson('/api/profile-photo')
        ->assertOk()
        ->assertJsonPath('profile_photo_url', null);

    $first = $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('first.jpg', 400, 400),
    ], ['Accept' => 'application/json'])->assertOk();

    $firstPath = $org['userA']->fresh()->profile_photo_path;
    Storage::disk('public')->assertExists($firstPath);

    $this->getJson('/api/profile-photo')
        ->assertOk()
        ->assertJsonPath('user.profile_photo_url', $first->json('profile_photo_url'));

    $second = $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('second.png', 500, 500),
    ], ['Accept' => 'application/json'])->assertOk();

    $secondPath = $org['userA']->fresh()->profile_photo_path;
    expect($secondPath)->not->toBe($firstPath)
        ->and($second->json('profile_photo_url'))->not->toBe($first->json('profile_photo_url'));
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);

    $this->deleteJson('/api/profile-photo')
        ->assertOk()
        ->assertJsonPath('profile_photo_url', null);

    expect($org['userA']->fresh()->profile_photo_path)->toBeNull()
        ->and($org['empA']->fresh()->profile_photo_path)->toBeNull();
    Storage::disk('public')->assertMissing($secondPath);
});

it('accepts webp photos and stores a compressed image', function () {
    $org = seedOrg();
    Sanctum::actingAs($org['director']);

    $this->post('/api/profile-photo', [
        'photo' => realWebpUpload(),
    ], ['Accept' => 'application/json'])->assertOk();

    $path = $org['director']->fresh()->profile_photo_path;
    expect($path)->toEndWith('.jpg');
    Storage::disk('public')->assertExists($path);
    $stored = Storage::disk('public')->get($path);
    $info = getimagesizefromstring($stored);
    expect($info[0])->toBe(512)->and($info[1])->toBe(512);
});

it('rejects invalid and oversized profile photos', function () {
    $org = seedOrg();
    Sanctum::actingAs($org['centerManager']);

    $invalidPath = tempnam(sys_get_temp_dir(), 'bad');
    file_put_contents($invalidPath, 'not-an-image');
    $invalid = new UploadedFile($invalidPath, 'photo.jpg', 'image/jpeg', null, true);

    $this->post('/api/profile-photo', [
        'photo' => $invalid,
    ], ['Accept' => 'application/json'])->assertStatus(422);

    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->create('notes.txt', 20, 'text/plain'),
    ], ['Accept' => 'application/json'])->assertStatus(422);

    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('huge.jpg', 800, 800)->size(5121),
    ], ['Accept' => 'application/json'])->assertStatus(422);

    expect($org['centerManager']->fresh()->profile_photo_path)->toBeNull();
});

it('prevents unauthenticated and cross-user profile photo changes', function () {
    $org = seedOrg();

    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('guest.jpg', 200, 200),
    ], ['Accept' => 'application/json'])->assertUnauthorized();

    $this->getJson('/api/profile-photo')->assertUnauthorized();
    $this->deleteJson('/api/profile-photo')->assertUnauthorized();

    Sanctum::actingAs($org['userA']);
    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('self.jpg', 220, 220),
        'user_id' => $org['admin']->id,
        'employee_id' => $org['empB']->id,
    ], ['Accept' => 'application/json'])->assertOk();

    expect($org['userA']->fresh()->profile_photo_path)->not->toBeNull()
        ->and($org['admin']->fresh()->profile_photo_path)->toBeNull()
        ->and($org['empB']->fresh()->profile_photo_path)->toBeNull();
});

it('keeps replaced photos from deleting another user file', function () {
    $org = seedOrg();
    $shared = UploadedFile::fake()->image('shared.jpg', 300, 300);
    app(ProfilePhotoPersister::class)->applyUploadToUser($org['userA'], $shared);
    $path = $org['userA']->fresh()->profile_photo_path;
    $org['admin']->forceFill(['profile_photo_path' => $path])->save();

    Sanctum::actingAs($org['userA']);
    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('next.jpg', 320, 320),
    ], ['Accept' => 'application/json'])->assertOk();

    Storage::disk('public')->assertExists($path);
    expect($org['admin']->fresh()->profile_photo_path)->toBe($path);
});

it('returns profile photos on login me and older employee payloads', function () {
    $org = seedOrg();
    Sanctum::actingAs($org['userA']);
    $this->post('/api/profile-photo', [
        'photo' => UploadedFile::fake()->image('login.jpg', 360, 360),
    ], ['Accept' => 'application/json'])->assertOk();

    $login = $this->postJson('/api/login', [
        'login_id' => '9000000001',
        'password' => 'Employee@123',
        'device_id' => 'photo-device-1',
    ])->assertOk();

    expect($login->json('user.profile_photo_url'))->toBeString()->not->toBeEmpty()
        ->and($login->json('employee.profile_photo_url'))->toBeString()->not->toBeEmpty()
        ->and($login->json('employee'))->toHaveKeys(['id', 'full_name', 'profile_photo_url']);

    $this->withToken($login->json('token'))
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('user.profile_photo_url', $login->json('user.profile_photo_url'));
});

it('includes profile photos in employee listings used by mobile and web', function () {
    $org = seedOrg();
    app(ProfilePhotoPersister::class)->applyUploadToUser(
        $org['userA'],
        UploadedFile::fake()->image('listed.jpg', 280, 280),
    );

    Sanctum::actingAs($org['centerManager']);
    $listing = $this->getJson('/api/manager/employees')->assertOk();
    $row = collect($listing->json('data'))->firstWhere('id', $org['empA']->id);
    expect($row['profile_photo_url'] ?? null)->toBeString()->not->toBeEmpty();

    Sanctum::actingAs($org['admin']);
    $adminListing = $this->getJson('/api/director/employees')->assertOk();
    $adminRow = collect($adminListing->json('data'))->firstWhere('employee_id', $org['empA']->id)
        ?? collect($adminListing->json('data'))->firstWhere('id', $org['empA']->id);
    expect($adminRow['profile_photo_url'] ?? null)->toBeString()->not->toBeEmpty();
});

it('does not change existing login and profile password flows', function () {
    $org = seedOrg();

    $this->postJson('/api/login', [
        'login_id' => '9000000001',
        'password' => 'wrong-password',
        'device_id' => 'photo-device-2',
    ])->assertStatus(422);

    $login = $this->postJson('/api/login', [
        'login_id' => 'admin',
        'password' => 'Director@123',
        'device_id' => 'photo-device-3',
    ])->assertOk();

    expect($login->json('user.role'))->toBe('admin')
        ->and($login->json('employee'))->toBeNull()
        ->and($login->json('user'))->toHaveKeys(['id', 'login_id', 'name', 'role', 'profile_photo_url']);
});
