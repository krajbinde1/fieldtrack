<?php

use App\Enums\UserRole;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;

function attachmentToken($test, User $user, string $name = 'bill.jpg'): string
{
    return $test->actingAs($user, 'sanctum')
        ->post('/api/expenses/receipts', [
            'receipt' => UploadedFile::fake()->image($name),
        ])
        ->assertCreated()
        ->json('data.token');
}

it('stores independent attachments on each expense and keeps a legacy receipt visible', function () {
    $org = seedOrg();
    $first = attachmentToken($this, $org['centerManager'], 'rent.jpg');
    $second = attachmentToken($this, $org['centerManager'], 'power.jpg');
    $third = attachmentToken($this, $org['centerManager'], 'note.jpg');

    $created = $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'draft',
            'payment_type' => 'wallet',
            'center_id' => $org['centerA']->id,
            'items' => json_encode([
                [
                    'expense_date' => '2026-11-20',
                    'type' => 'building_rent',
                    'expense_classification' => 'operating',
                    'amount' => 1000,
                    'description' => 'Rent',
                    'attachment_tokens' => [$first, $second],
                ],
                [
                    'expense_date' => '2026-11-21',
                    'type' => 'electricity_utilities',
                    'expense_classification' => 'operating',
                    'amount' => 400,
                    'description' => 'Power',
                    'attachment_tokens' => [$third],
                ],
            ]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.total_amount', '1400.00')
        ->assertJsonPath('data.items.0.attachment_count', 2)
        ->assertJsonPath('data.items.1.attachment_count', 1)
        ->assertJsonPath('data.items.0.has_receipt', true);

    $claimId = $created->json('data.id');
    $firstNames = collect($created->json('data.items.0.attachments'))->pluck('name');
    $secondNames = collect($created->json('data.items.1.attachments'))->pluck('name');
    expect($firstNames->all())->toBe(['rent.jpg', 'power.jpg'])
        ->and($secondNames->all())->toBe(['note.jpg'])
        ->and($created->json('data.items.0.id'))->not->toBe($created->json('data.items.1.id'));

    $legacy = $this->actingAs($org['userA'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'draft',
            'items' => json_encode([[
                'expense_date' => '2026-11-20',
                'type' => 'food',
                'amount' => 250,
                'description' => 'Field lunch',
            ]]),
            'receipts' => [
                UploadedFile::fake()->image('receipt.jpg'),
            ],
        ])
        ->assertCreated();
    expect($legacy->json('data.items.0.has_receipt'))->toBeTrue()
        ->and($legacy->json('data.items.0.attachments'))->toHaveCount(1);

    $kept = collect($created->json('data.items.0.attachments'))->pluck('id')->all();
    $extra = attachmentToken($this, $org['centerManager'], 'added.jpg');
    $updated = $this->actingAs($org['centerManager'], 'sanctum')
        ->patch('/api/expenses/'.$claimId, [
            'action' => 'draft',
            'payment_type' => 'wallet',
            'center_id' => $org['centerB']->id,
            'items' => json_encode([
                [
                    'id' => $created->json('data.items.0.id'),
                    'expense_date' => '2026-11-20',
                    'type' => 'building_rent',
                    'amount' => 1200,
                    'description' => 'Rent revised',
                    'keep_attachment_ids' => $kept,
                    'attachment_tokens' => [$extra],
                ],
                [
                    'id' => $created->json('data.items.1.id'),
                    'expense_date' => '2026-11-21',
                    'type' => 'electricity_utilities',
                    'amount' => 400,
                    'description' => 'Power',
                    'keep_attachment_ids' => [$created->json('data.items.1.attachments.0.id')],
                ],
            ]),
        ])
        ->assertOk()
        ->assertJsonPath('data.id', $claimId)
        ->assertJsonPath('data.total_amount', '1600.00')
        ->assertJsonPath('data.payment_type', 'wallet')
        ->assertJsonPath('data.items.0.attachment_count', 3)
        ->assertJsonPath('data.items.1.attachment_count', 1)
        ->assertJsonPath('data.items.0.description', 'Rent revised')
        ->assertJsonPath('data.center_id', $org['centerA']->id)
        ->assertJsonPath('data.content_revision', 1);

    expect($updated->json('data.last_edited_by'))->toBe($org['centerManager']->name);
    $claim = ExpenseClaim::query()->findOrFail($claimId);
    expect((int) $claim->created_by_user_id)->toBe((int) $org['centerManager']->id)
        ->and((int) $claim->center_id)->toBe((int) $org['centerA']->id);
});

it('lets the owner edit until the first approval and then locks the expense', function () {
    $org = seedOrg();
    $this->actingAs($org['admin'], 'sanctum')->postJson('/api/wallets/fund-transfers', [
        'center_id' => $org['centerA']->id,
        'amount' => '5000.00',
        'payment_date' => '2026-11-20',
        'payment_mode' => 'cash',
        'idempotency_key' => 'attachment-edit-fund',
    ])->assertCreated();
    $coordinator = User::query()->create([
        'name' => 'Expense Coordinator',
        'email' => 'expense-coord@test.local',
        'login_id' => 'expensecoord',
        'password' => Hash::make('Coordinator@123'),
        'role' => UserRole::CenterCoordinator->value,
        'is_active' => true,
    ]);
    $coordinator->coordinatedCenters()->attach($org['centerA']->id);
    $token = attachmentToken($this, $org['centerManager']);
    $created = $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'submit',
            'payment_type' => 'wallet',
            'center_id' => $org['centerA']->id,
            'items' => json_encode([[
                'expense_date' => '2026-11-20',
                'type' => 'office_expenses',
                'expense_classification' => 'operating',
                'amount' => 80,
                'description' => 'Stationery',
                'attachment_tokens' => [$token],
            ]]),
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending_center_coordinator')
        ->assertJsonPath('data.editable', true);

    $id = $created->json('data.id');
    $itemId = $created->json('data.items.0.id');
    $attachmentId = $created->json('data.items.0.attachments.0.id');

    $this->actingAs($org['userA'], 'sanctum')
        ->patch('/api/expenses/'.$id, [
            'action' => 'draft',
            'items' => json_encode([[
                'id' => $itemId,
                'expense_date' => '2026-11-20',
                'type' => 'office_expenses',
                'amount' => 90,
                'description' => 'Tampered',
                'keep_attachment_ids' => [$attachmentId],
            ]]),
        ])
        ->assertForbidden();

    $edited = $this->actingAs($org['centerManager'], 'sanctum')
        ->patch('/api/expenses/'.$id, [
            'action' => 'submit',
            'payment_type' => 'wallet',
            'items' => json_encode([[
                'id' => $itemId,
                'expense_date' => '2026-11-20',
                'type' => 'office_expenses',
                'expense_classification' => 'operating',
                'amount' => 95,
                'description' => 'Stationery updated',
                'keep_attachment_ids' => [$attachmentId],
            ]]),
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_center_coordinator')
        ->assertJsonPath('data.total_amount', '95.00')
        ->assertJsonPath('data.items.0.attachment_count', 1)
        ->assertJsonPath('data.content_revision', 1);

    $this->actingAs($coordinator, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', ['content_revision' => 0])
        ->assertStatus(422)
        ->assertJsonPath('errors.content_revision.0', 'Reload the latest expense details before approval.');

    $this->actingAs($coordinator, 'sanctum')
        ->postJson('/api/director/expenses/'.$id.'/approve', [
            'content_revision' => $edited->json('data.content_revision'),
            'remarks' => 'Checked',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'pending_director')
        ->assertJsonPath('data.edit_locked', true)
        ->assertJsonPath('data.edit_lock_message', 'This expense has been approved and can no longer be edited.');

    $this->actingAs($org['centerManager'], 'sanctum')
        ->patch('/api/expenses/'.$id, [
            'action' => 'draft',
            'items' => json_encode([[
                'id' => $itemId,
                'expense_date' => '2026-11-20',
                'type' => 'office_expenses',
                'amount' => 10,
                'description' => 'After approval',
                'keep_attachment_ids' => [$attachmentId],
            ]]),
        ])
        ->assertStatus(422)
        ->assertJsonPath('errors.status.0', 'This expense has been approved and can no longer be edited.');

    $this->actingAs($coordinator, 'sanctum')
        ->get('/api/director/expenses/'.$id.'/items/'.$itemId.'/attachments/'.$attachmentId)
        ->assertOk();
});

it('rejects an attachment that is too large or beyond the expense limit', function () {
    $org = seedOrg();
    $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses/receipts', [
            'receipt' => UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf'),
        ])
        ->assertStatus(422);

    $tokens = [];
    for ($index = 0; $index < 11; $index++) {
        $tokens[] = attachmentToken($this, $org['centerManager'], 'file-'.$index.'.jpg');
    }

    $this->actingAs($org['centerManager'], 'sanctum')
        ->post('/api/expenses', [
            'action' => 'draft',
            'center_id' => $org['centerA']->id,
            'items' => json_encode([[
                'expense_date' => '2026-11-20',
                'type' => 'office_expenses',
                'amount' => 10,
                'description' => 'Too many files',
                'attachment_tokens' => $tokens,
            ]]),
        ])
        ->assertStatus(422);
});
