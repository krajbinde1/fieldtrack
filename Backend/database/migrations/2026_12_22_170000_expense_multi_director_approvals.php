<?php

use App\Enums\ExpenseClaimStatus;
use App\Models\Center;
use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseApproverResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->json('required_director_user_ids')->nullable()->after('designated_approver_id');
        });

        Schema::table('expense_approvals', function (Blueprint $table): void {
            $table->dropUnique(['expense_claim_id', 'level']);
            $table->unique(
                ['expense_claim_id', 'level', 'user_id'],
                'expense_approvals_claim_level_user_unique',
            );
        });

        $resolver = app(ExpenseApproverResolver::class);

        ExpenseClaim::query()
            ->where('status', ExpenseClaimStatus::PendingDirector->value)
            ->whereNull('required_director_user_ids')
            ->orderBy('id')
            ->chunkById(100, function ($claims) use ($resolver): void {
                foreach ($claims as $claim) {
                    $center = Center::query()->find($claim->center_id);
                    if ($center === null) {
                        continue;
                    }
                    $ids = $resolver
                        ->directors($center, (int) $claim->created_by_user_id)
                        ->pluck('id')
                        ->map(fn ($id): int => (int) $id)
                        ->values()
                        ->all();
                    if ($ids !== []) {
                        $claim->update(['required_director_user_ids' => $ids]);
                    }
                }
            });

    }

    public function down(): void
    {
        Schema::table('expense_approvals', function (Blueprint $table): void {
            $table->dropUnique('expense_approvals_claim_level_user_unique');
            $table->unique(['expense_claim_id', 'level']);
        });

        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->dropColumn('required_director_user_ids');
        });
    }
};