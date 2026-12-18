<?php

use App\Enums\ExpenseClaimStatus;
use App\Models\AppNotification;
use App\Models\Center;
use App\Models\ExpenseApproval;
use App\Models\ExpenseClaim;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\Notifications\ExpensePushNotifier;
use Illuminate\Support\Facades\Hash;

function playReviewSecrets(): array
{
    $secrets = [
        'SKILLNEXUS_REVIEW_MANAGER_PASSWORD' => 'Aa1!'.bin2hex(random_bytes(8)),
        'SKILLNEXUS_REVIEW_COORDINATOR_PASSWORD' => 'Aa1!'.bin2hex(random_bytes(8)),
        'SKILLNEXUS_REVIEW_DIRECTOR_PASSWORD' => 'Aa1!'.bin2hex(random_bytes(8)),
        'SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD' => 'Aa1!'.bin2hex(random_bytes(8)),
        'SKILLNEXUS_REVIEW_FINANCE_PASSWORD' => 'Aa1!'.bin2hex(random_bytes(8)),
    ];

    foreach ($secrets as $key => $value) {
        putenv($key.'='.$value);
    }

    return $secrets;
}

function playReviewLogin(string $loginId, string $password, string $deviceId = 'play-review-device')
{
    return test()->postJson('/api/login', [
        'login_id' => $loginId,
        'password' => $password,
        'device_id' => $deviceId,
    ]);
}

it('creates isolated play review accounts that can sign in without a password change', function () {
    $org = seedOrg();
    $directorHash = $org['director']->password;
    $secrets = playReviewSecrets();

    $this->artisan('skillnexus:play-review-demo')->assertSuccessful();
    $this->artisan('skillnexus:play-review-demo')->assertSuccessful();

    foreach (array_keys($secrets) as $name) {
        putenv($name);
    }
    $passwordHashes = User::query()
        ->whereIn('login_id', array_keys([
            'playreview.manager' => true,
            'playreview.coordinator' => true,
            'playreview.director' => true,
            'playreview.employee' => true,
            'playreview.finance' => true,
        ]))
        ->pluck('password', 'login_id');
    $this->artisan('skillnexus:play-review-demo')->assertSuccessful();
    expect(User::query()->where('login_id', 'playreview.finance')->value('password'))->toBe($passwordHashes['playreview.finance'])
        ->and(User::query()->where('login_id', 'playreview.manager')->value('password'))->toBe($passwordHashes['playreview.manager'])
        ->and(ExpenseClaim::query()->whereIn('claim_number', [
            'PLAY-REVIEW-FINANCE-1',
            'PLAY-REVIEW-FINANCE-2',
            'PLAY-REVIEW-FINANCE-3',
        ])->count())->toBe(3);

    expect(Center::query()->where('code', 'PLAYREVIEW')->count())->toBe(1);
    expect(User::query()->where('is_play_review', true)->count())->toBe(5);
    expect($org['director']->fresh()->password)->toBe($directorHash);
    expect($org['centerA']->fresh()->is_play_review)->toBeFalse();

    $demo = Center::query()->where('code', 'PLAYREVIEW')->firstOrFail();
    $reviewDirector = User::query()->where('login_id', 'playreview.director')->firstOrFail();
    $reviewDirector->directedCenters()->sync([$demo->id, $org['centerA']->id]);

    foreach ([
        'playreview.manager' => $secrets['SKILLNEXUS_REVIEW_MANAGER_PASSWORD'],
        'playreview.coordinator' => $secrets['SKILLNEXUS_REVIEW_COORDINATOR_PASSWORD'],
        'playreview.director' => $secrets['SKILLNEXUS_REVIEW_DIRECTOR_PASSWORD'],
        'playreview.employee' => $secrets['SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD'],
    ] as $loginId => $password) {
        playReviewLogin($loginId, $password)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user.must_change_password', false)
            ->assertJsonMissing(['otp' => true]);
    }

    playReviewLogin('playreview.employee', $secrets['SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD'], 'second-review-device')
        ->assertOk()
        ->assertJsonPath('success', true);

    $financeLogin = playReviewLogin('playreview.finance', $secrets['SKILLNEXUS_REVIEW_FINANCE_PASSWORD'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('user.role', 'finance_team')
        ->assertJsonPath('user.must_change_password', false)
        ->assertJsonMissing(['otp' => true]);

    $this->app['auth']->forgetGuards();
    $financeToken = $financeLogin->json('token');
    $this->withToken($financeToken)
        ->getJson('/api/finance/dashboard')
        ->assertOk()
        ->assertJsonPath('data.assigned_centers', 1)
        ->assertJsonPath('data.centers.0.center_name', 'SkillNexus Demo Training Center');
    $this->withToken($financeToken)
        ->getJson('/api/wallets/'.$org['centerA']->id)
        ->assertForbidden();
    $this->withToken($financeToken)
        ->getJson('/api/director/centers')
        ->assertForbidden();
    $this->withToken($financeToken)
        ->postJson('/api/wallets/fund-transfers', [])
        ->assertForbidden();
    $this->app['auth']->forgetGuards();

    $normalPassword = 'Aa1!'.bin2hex(random_bytes(8));
    $org['director']->update(['password' => $normalPassword, 'must_change_password' => false]);

    $this->postJson('/api/login', [
        'login_id' => 'fielddirector',
        'password' => $normalPassword,
        'device_id' => 'normal-director-device',
    ])->assertOk()->assertJsonPath('user.must_change_password', false);

    $this->postJson('/api/login', [
        'login_id' => 'fielddirector',
        'password' => $normalPassword,
        'device_id' => 'another-normal-device',
    ])->assertForbidden();

    $directorLogin = playReviewLogin('playreview.director', $secrets['SKILLNEXUS_REVIEW_DIRECTOR_PASSWORD'], 'director-review-device');
    $token = $directorLogin->json('token');

    $this->withToken($token)
        ->getJson('/api/director/centers')
        ->assertOk()
        ->assertJsonFragment(['name' => 'SkillNexus Demo Training Center'])
        ->assertJsonMissing(['name' => 'Center A']);

    $this->withToken($token)
        ->getJson('/api/director/centers/'.$org['centerA']->id)
        ->assertForbidden();

    $this->withToken($token)
        ->getJson('/api/director/employees')
        ->assertOk()
        ->assertJsonMissing(['full_name' => 'Emp A'])
        ->assertJsonFragment(['full_name' => 'Rohan Patil']);

    ExpenseClaim::query()->create([
        'employee_id' => $org['empA']->id,
        'center_id' => $org['centerA']->id,
        'created_by_user_id' => $org['userA']->id,
        'claim_number' => 'REAL-CENTER-CLAIM',
        'status' => 'pending_director',
        'payment_status' => 'unpaid',
        'current_level' => 3,
        'total_amount' => 10,
    ]);
    $realClaimId = ExpenseClaim::query()->where('claim_number', 'REAL-CENTER-CLAIM')->value('id');
    foreach ([1, 2] as $level) {
        ExpenseApproval::query()->create([
            'expense_claim_id' => $realClaimId,
            'level' => $level,
            'action' => 'approved',
            'user_id' => $org['centerManager']->id,
            'approver_name' => 'CM',
            'role' => 'center_manager',
            'remarks' => 'Outside the demo center.',
        ]);
    }
    PayrollRun::query()->create([
        'center_id' => $org['centerA']->id,
        'year' => 2024,
        'month' => 1,
        'status' => PayrollRun::PENDING_DIRECTOR,
        'structure_method' => 'simple',
        'calendar_days' => 31,
        'settings_snapshot' => ['source' => 'real'],
    ]);

    $this->withToken($token)
        ->getJson('/api/director/expenses?status=pending')
        ->assertOk()
        ->assertJsonFragment(['claim_number' => 'PLAY-REVIEW-DIRECTOR'])
        ->assertJsonMissing(['claim_number' => 'REAL-CENTER-CLAIM'])
        ->assertJsonMissing(['claim_number' => 'PLAY-REVIEW-FINANCE-1']);

    $this->app['auth']->forgetGuards();
    $this->withToken($financeToken)
        ->getJson('/api/finance/expenses?status=pending')
        ->assertOk()
        ->assertJsonFragment(['claim_number' => 'PLAY-REVIEW-FINANCE-1'])
        ->assertJsonFragment(['claim_number' => 'PLAY-REVIEW-FINANCE-2'])
        ->assertJsonFragment(['claim_number' => 'PLAY-REVIEW-FINANCE-3'])
        ->assertJsonMissing(['claim_number' => 'PLAY-REVIEW-DIRECTOR'])
        ->assertJsonMissing(['claim_number' => 'PLAY-REVIEW-MANAGER'])
        ->assertJsonMissing(['claim_number' => 'PLAY-REVIEW-COORDINATOR'])
        ->assertJsonMissing(['claim_number' => 'PLAY-REVIEW-PAID'])
        ->assertJsonMissing(['claim_number' => 'REAL-CENTER-CLAIM']);

    $employeePayable = ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-FINANCE-1')->firstOrFail();
    $managerPayable = ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-FINANCE-3')->firstOrFail();
    expect($employeePayable->approvals()->orderBy('level')->pluck('level')->all())->toBe([1, 2, 3])
        ->and($employeePayable->approvals()->where('action', 'approved')->count())->toBe(3)
        ->and($managerPayable->approvals()->orderBy('level')->pluck('level')->all())->toBe([2, 3])
        ->and(ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-MANAGER')->value('status'))->toBe(ExpenseClaimStatus::PendingCenterManager)
        ->and(ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-COORDINATOR')->value('status'))->toBe(ExpenseClaimStatus::PendingCenterCoordinator)
        ->and(ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-DIRECTOR')->value('status'))->toBe(ExpenseClaimStatus::PendingDirector)
        ->and(ExpenseClaim::query()->where('claim_number', 'REAL-CENTER-CLAIM')->value('center_id'))->toBe($org['centerA']->id);

    $this->withToken($token)
        ->getJson('/api/payroll/runs')
        ->assertOk()
        ->assertJsonMissing(['center_id' => $org['centerA']->id]);

    $admin = $org['admin'];
    $demoClaim = ExpenseClaim::query()->where('claim_number', 'PLAY-REVIEW-DIRECTOR')->firstOrFail();
    app(ExpensePushNotifier::class)->notifyUser(
        $admin,
        $demoClaim,
        'expense_pending_level_3',
        'Should not arrive',
        'Demo activity must stay inside the demo center.',
        '/director/expenses/'.$demoClaim->id,
    );
    expect(AppNotification::query()->where('user_id', $admin->id)->count())->toBe(0);

    $this->app['auth']->forgetGuards();
    $managerLogin = playReviewLogin('playreview.manager', $secrets['SKILLNEXUS_REVIEW_MANAGER_PASSWORD'], 'manager-review-device');
    $this->app['auth']->forgetGuards();
    $this->withToken($managerLogin->json('token'))
        ->getJson('/api/manager/centers')
        ->assertOk()
        ->assertJsonFragment(['name' => 'SkillNexus Demo Training Center'])
        ->assertJsonMissing(['name' => 'Center A']);

    expect(Hash::check($secrets['SKILLNEXUS_REVIEW_EMPLOYEE_PASSWORD'], User::query()->where('login_id', 'playreview.employee')->value('password')))->toBeTrue();
});

it('refuses to create play review accounts on production until the operator confirms', function () {
    $this->app['env'] = 'production';

    $this->artisan('skillnexus:play-review-demo')->assertFailed();

    expect(Center::query()->where('code', 'PLAYREVIEW')->exists())->toBeFalse();
});
