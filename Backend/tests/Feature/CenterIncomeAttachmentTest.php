<?php

use App\Enums\CenterIncomeStatus;
use App\Enums\UserRole;
use App\Filament\Pages\ManageCenterIncomes;
use App\Models\CenterIncome;
use App\Models\User;
use App\Services\AdminCenterContext;
use App\Services\Finance\CenterFinancialOverviewService;
use App\Services\Finance\CenterIncomeAttachmentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

function incomeCoordinator(array $org, string $centerKey = 'centerA'): User
{
    $coordinator = User::query()->create([
        'name' => 'Income Coord '.$centerKey,
        'email' => 'income-'.$centerKey.'-'.uniqid().'@test.local',
        'login_id' => 'incomecoord'.substr(uniqid(), -6),
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org[$centerKey]->id);

    return $coordinator;
}

it('stores multiple supporting documents and keeps financial totals unchanged', function () {
    Storage::fake('local');
    $org = seedOrg();
    Sanctum::actingAs($org['director']);

    $before = app(CenterFinancialOverviewService::class)
        ->overview($org['director'], (int) $org['centerA']->id, 'all_time', null, null);

    $response = $this->post('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 2500,
        'income_date' => '2026-08-01',
        'category' => 'Training fees',
        'status' => 'verified',
        'documents' => [
            UploadedFile::fake()->image('fee-receipt.jpg'),
            UploadedFile::fake()->create('grant-letter.pdf', 24, 'application/pdf'),
        ],
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.amount', '2500.00')
        ->assertJsonCount(2, 'data.documents');

    $income = CenterIncome::query()->findOrFail($response->json('data.id'));
    expect($income->documents)->toHaveCount(2)
        ->and($income->publicDocuments()[0])->not->toHaveKey('path')
        ->and($response->json('data.documents.0'))->not->toHaveKey('path');

    foreach ($income->documents as $document) {
        Storage::disk('local')->assertExists($document['path']);
    }

    $after = app(CenterFinancialOverviewService::class)
        ->overview($org['director'], (int) $org['centerA']->id, 'all_time', null, null);

    expect($after['total_income'])->toBe(round(((float) $before['total_income']) + 2500, 2))
        ->and($after['total_income'])->toBe(2500.0);

    $this->getJson('/api/director/centers/'.$org['centerA']->id.'/financial-overview?period=all_time')
        ->assertOk()
        ->assertJsonPath('data.total_income', 2500);

    $documentId = $income->documents[0]['id'];
    $this->get('/api/director/centers/'.$org['centerA']->id.'/incomes/'.$income->id.'/documents/'.$documentId)
        ->assertOk()
        ->assertHeader('x-content-type-options', 'nosniff');
});

it('rejects unsupported mime types and oversized supporting documents', function () {
    Storage::fake('local');
    $org = seedOrg();
    Sanctum::actingAs($org['director']);

    $this->post('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 100,
        'income_date' => '2026-08-02',
        'category' => 'Grant',
        'documents' => [
            UploadedFile::fake()->create('notes.webp', 20, 'image/webp'),
        ],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $this->post('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 100,
        'income_date' => '2026-08-02',
        'category' => 'Grant',
        'documents' => [
            UploadedFile::fake()->create('payload.exe', 20, 'application/x-msdownload'),
        ],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $this->post('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 100,
        'income_date' => '2026-08-02',
        'category' => 'Grant',
        'documents' => [
            UploadedFile::fake()->create('huge.pdf', CenterIncomeAttachmentService::MAX_KILOBYTES + 1, 'application/pdf'),
        ],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    expect(CenterIncome::query()->count())->toBe(0);
});

it('forbids cross-center income uploads and document downloads', function () {
    Storage::fake('local');
    $org = seedOrg();
    $coordinator = incomeCoordinator($org, 'centerA');

    Sanctum::actingAs($org['director']);
    $created = $this->post('/api/director/centers/'.$org['centerB']->id.'/incomes', [
        'amount' => 800,
        'income_date' => '2026-08-03',
        'category' => 'Donation',
        'documents' => [
            UploadedFile::fake()->image('center-b.jpg'),
        ],
    ], ['Accept' => 'application/json'])->assertCreated();

    $incomeId = $created->json('data.id');
    $documentId = $created->json('data.documents.0.id');

    Sanctum::actingAs($coordinator);
    $this->post('/api/director/centers/'.$org['centerB']->id.'/incomes', [
        'amount' => 50,
        'income_date' => '2026-08-03',
        'category' => 'Blocked',
        'documents' => [
            UploadedFile::fake()->image('blocked.jpg'),
        ],
    ], ['Accept' => 'application/json'])->assertForbidden();

    $this->get('/api/director/centers/'.$org['centerB']->id.'/incomes/'.$incomeId.'/documents/'.$documentId)
        ->assertForbidden();

    $this->getJson('/api/director/centers/'.$org['centerA']->id.'/incomes')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('returns 403 when a web user from another center downloads an income document', function () {
    Storage::fake('local');
    $org = seedOrg();
    $coordinator = incomeCoordinator($org, 'centerA');

    $file = UploadedFile::fake()->create('sponsor.pdf', 16, 'application/pdf');
    $income = CenterIncome::query()->create([
        'center_id' => $org['centerB']->id,
        'amount' => 900,
        'income_date' => '2026-08-04',
        'category' => 'Sponsorship',
        'status' => CenterIncomeStatus::Verified,
        'created_by_user_id' => $org['director']->id,
    ]);
    $stored = app(CenterIncomeAttachmentService::class)->storeOne($income, $file);
    $income->update(['documents' => [$stored]]);

    $this->actingAs($coordinator)
        ->get('/admin/center-incomes/'.$income->id.'/documents/'.$stored['id'])
        ->assertForbidden();

    $this->actingAs($coordinator)
        ->get('/admin/center-incomes/'.$income->id.'/documents/'.$stored['id'].'/download')
        ->assertForbidden();

    $this->actingAs($org['director'])
        ->get('/admin/center-incomes/'.$income->id.'/documents/'.$stored['id'])
        ->assertOk();
});

it('lets filament save income with supporting documents for the selected center', function () {
    Storage::fake('local');
    $org = seedOrg();
    session()->put(AdminCenterContext::SESSION_KEY, $org['centerA']->id);

    Livewire::actingAs($org['director'])
        ->test(ManageCenterIncomes::class)
        ->set('incomeData.amount', '1750')
        ->set('incomeData.income_date', '2026-08-05')
        ->set('incomeData.category', 'Workshop')
        ->set('incomeData.status', CenterIncomeStatus::Verified->value)
        ->set('incomeData.documents', [
            UploadedFile::fake()->image('workshop.jpg'),
            UploadedFile::fake()->create('attendance.pdf', 18, 'application/pdf'),
        ])
        ->call('saveIncome')
        ->assertHasNoFormErrors();

    $income = CenterIncome::query()->where('center_id', $org['centerA']->id)->first();
    expect($income)->not->toBeNull()
        ->and($income->documents)->toHaveCount(2)
        ->and((float) $income->amount)->toBe(1750.0);

    $overview = app(CenterFinancialOverviewService::class)
        ->overview($org['director'], (int) $org['centerA']->id, 'all_time', null, null);
    expect($overview['total_income'])->toBe(1750.0);
});

it('keeps cancelled income documents for audit history', function () {
    Storage::fake('local');
    $org = seedOrg();
    Sanctum::actingAs($org['director']);

    $created = $this->post('/api/director/centers/'.$org['centerA']->id.'/incomes', [
        'amount' => 400,
        'income_date' => '2026-08-06',
        'category' => 'Misc',
        'documents' => [
            UploadedFile::fake()->image('misc.jpg'),
        ],
    ], ['Accept' => 'application/json'])->assertCreated();

    $income = CenterIncome::query()->findOrFail($created->json('data.id'));
    $path = $income->documents[0]['path'];

    $this->postJson('/api/director/centers/'.$org['centerA']->id.'/incomes/'.$income->id.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    Storage::disk('local')->assertExists($path);
    expect($income->fresh()->documents)->toHaveCount(1)
        ->and($income->fresh()->status)->toBe(CenterIncomeStatus::Cancelled);

    $this->getJson('/api/director/centers/'.$org['centerA']->id.'/financial-overview?period=all_time')
        ->assertOk()
        ->assertJsonPath('data.total_income', 0);
});
