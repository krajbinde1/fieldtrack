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
    private const CLAIM_ID_INDEX = 'expense_approvals_expense_claim_id_index';

    private const LEGACY_LEVEL_UNIQUE = 'expense_approvals_expense_claim_id_level_unique';

    private const MULTI_DIRECTOR_UNIQUE = 'expense_approvals_claim_level_user_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('expense_claims', 'required_director_user_ids')) {
            Schema::table('expense_claims', function (Blueprint $table): void {
                $column = $table->json('required_director_user_ids')->nullable();
                if (Schema::getConnection()->getDriverName() !== 'sqlite') {
                    $column->after('designated_approver_id');
                }
            });
        }

        $this->upgradeExpenseApprovalIndexes();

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
        if (! Schema::hasTable('expense_approvals')) {
            $this->dropRequiredDirectorColumn();

            return;
        }

        if (! $this->hasIndex('expense_approvals', self::LEGACY_LEVEL_UNIQUE)) {
            Schema::table('expense_approvals', function (Blueprint $table): void {
                $table->unique(['expense_claim_id', 'level'], self::LEGACY_LEVEL_UNIQUE);
            });
        }

        if ($this->hasIndex('expense_approvals', self::MULTI_DIRECTOR_UNIQUE)) {
            Schema::table('expense_approvals', function (Blueprint $table): void {
                $table->dropUnique(self::MULTI_DIRECTOR_UNIQUE);
            });
        }

        $this->dropRequiredDirectorColumn();
    }

    private function upgradeExpenseApprovalIndexes(): void
    {
        if (! Schema::hasTable('expense_approvals')) {
            return;
        }

        if (! $this->foreignKeySupportedOnExpenseClaimId()) {
            Schema::table('expense_approvals', function (Blueprint $table): void {
                $table->index('expense_claim_id', self::CLAIM_ID_INDEX);
            });
        }

        if (! $this->hasIndex('expense_approvals', self::MULTI_DIRECTOR_UNIQUE)) {
            Schema::table('expense_approvals', function (Blueprint $table): void {
                $table->unique(
                    ['expense_claim_id', 'level', 'user_id'],
                    self::MULTI_DIRECTOR_UNIQUE,
                );
            });
        }

        if ($this->hasIndex('expense_approvals', self::LEGACY_LEVEL_UNIQUE)) {
            Schema::table('expense_approvals', function (Blueprint $table): void {
                $table->dropUnique(self::LEGACY_LEVEL_UNIQUE);
            });
        }
    }

    private function foreignKeySupportedOnExpenseClaimId(): bool
    {
        if ($this->hasIndex('expense_approvals', self::CLAIM_ID_INDEX)) {
            return true;
        }

        if ($this->hasIndex('expense_approvals', self::MULTI_DIRECTOR_UNIQUE)) {
            return true;
        }

        foreach ($this->indexesOnTable('expense_approvals') as $index) {
            if (($index['primary'] ?? false) === true) {
                continue;
            }

            $columns = array_map('trim', $index['columns'] ?? []);
            if (($columns[0] ?? null) !== 'expense_claim_id') {
                continue;
            }

            foreach (Schema::getForeignKeys('expense_approvals') as $foreignKey) {
                $foreignColumns = array_map('trim', $foreignKey['columns'] ?? []);
                if ($this->indexPrefixesForeignKey($columns, $foreignColumns)) {
                    return true;
                }
            }
        }

        return Schema::getForeignKeys('expense_approvals') === [];
    }

    /**
     * @param  list<string>  $indexColumns
     * @param  list<string>  $foreignColumns
     */
    private function indexPrefixesForeignKey(array $indexColumns, array $foreignColumns): bool
    {
        if ($indexColumns === [] || $foreignColumns === []) {
            return false;
        }

        foreach ($foreignColumns as $position => $column) {
            if (($indexColumns[$position] ?? null) !== $column) {
                return false;
            }
        }

        return true;
    }

    private function dropRequiredDirectorColumn(): void
    {
        if (Schema::hasColumn('expense_claims', 'required_director_user_ids')) {
            Schema::table('expense_claims', function (Blueprint $table): void {
                $table->dropColumn('required_director_user_ids');
            });
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function indexesOnTable(string $table): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return Schema::getIndexes($table);
    }

    private function hasIndex(string $table, string $name): bool
    {
        foreach ($this->indexesOnTable($table) as $index) {
            $indexName = $index['name'] ?? '';
            if ($indexName === $name || strcasecmp($indexName, $name) === 0) {
                return true;
            }
        }

        return false;
    }
};