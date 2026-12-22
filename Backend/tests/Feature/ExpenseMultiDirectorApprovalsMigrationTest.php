<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExpenseMultiDirectorApprovalsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION_PATH = 'database/migrations/2026_12_22_170000_expense_multi_director_approvals.php';

    private const LEGACY_LEVEL_UNIQUE = 'expense_approvals_expense_claim_id_level_unique';

    private const MULTI_DIRECTOR_UNIQUE = 'expense_approvals_claim_level_user_unique';

    public function test_migration_is_idempotent_when_re_run(): void
    {
        $migration = $this->loadMigration();

        $migration->up();
        $migration->up();

        $this->assertFinalExpenseApprovalIndexes();
    }

    public function test_migration_completes_when_only_claim_column_was_applied(): void
    {
        $migration = $this->loadMigration();

        $migration->down();
        $this->assertTrue(Schema::hasColumn('expense_claims', 'required_director_user_ids') === false);

        Schema::table('expense_claims', function ($table): void {
            $table->json('required_director_user_ids')->nullable();
        });

        $this->assertTrue($this->hasIndex(self::LEGACY_LEVEL_UNIQUE));
        $this->assertFalse($this->hasIndex(self::MULTI_DIRECTOR_UNIQUE));

        $migration->up();

        $this->assertFinalExpenseApprovalIndexes();
    }

    public function test_migration_on_mysql_when_configured(): void
    {
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Set DB_CONNECTION=mysql to run this test against a MySQL database.');

            return;
        }

        $migration = $this->loadMigration();

        $migration->down();
        $migration->up();
        $migration->up();

        $this->assertFinalExpenseApprovalIndexes();

        $foreignKeys = Schema::getForeignKeys('expense_approvals');
        $claimForeignKeys = array_values(array_filter(
            $foreignKeys,
            fn (array $fk): bool => in_array('expense_claim_id', $fk['columns'] ?? [], true),
        ));

        $this->assertNotEmpty($claimForeignKeys);
    }

    private function assertFinalExpenseApprovalIndexes(): void
    {
        $this->assertTrue(Schema::hasColumn('expense_claims', 'required_director_user_ids'));
        $this->assertTrue($this->hasIndex(self::MULTI_DIRECTOR_UNIQUE));
        $this->assertFalse($this->hasIndex(self::LEGACY_LEVEL_UNIQUE));
    }

    private function hasIndex(string $name): bool
    {
        foreach (Schema::getIndexes('expense_approvals') as $index) {
            if (($index['name'] ?? '') === $name) {
                return true;
            }
        }

        return false;
    }

    private function loadMigration(): object
    {
        return require base_path(self::MIGRATION_PATH);
    }
}