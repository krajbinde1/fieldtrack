<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('center_budget_withdrawals')) {
            Schema::table('center_budget_withdrawals', function (Blueprint $table) {
                if (! Schema::hasColumn('center_budget_withdrawals', 'center_fund_credit_id')) {
                    $table->unsignedBigInteger('center_fund_credit_id')->nullable()->after('budget_withdrawal_request_id');
                }
                if (! Schema::hasColumn('center_budget_withdrawals', 'opening_principal')) {
                    $table->boolean('opening_principal')->default(false)->after('center_fund_credit_id');
                }
            });
            $this->ensureIndex('center_budget_withdrawals', ['center_fund_credit_id'], 'cbw_credit_idx');
            $this->ensureForeignKey('center_budget_withdrawals', 'center_fund_credit_id', 'center_fund_credits', 'cbw_credit_fk', 'null');
        }

        if (! Schema::hasTable('center_interest_payment_allocations')) {
            Schema::create('center_interest_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('center_interest_settlement_id');
                $table->unsignedBigInteger('center_budget_withdrawal_id')->nullable();
                $table->unsignedBigInteger('center_fund_credit_id')->nullable();
                $table->boolean('opening_principal')->default(false);
                $table->decimal('amount', 14, 2);
                $table->date('allocated_on');
                $table->timestamps();
            });
        }
        $this->ensureIndex('center_interest_payment_allocations', ['center_id', 'allocated_on'], 'cipa_center_date_idx');
        $this->ensureIndex('center_interest_payment_allocations', ['center_interest_settlement_id'], 'cipa_settlement_idx');
        $this->ensureForeignKey('center_interest_payment_allocations', 'center_id', 'centers', 'cipa_center_fk', 'cascade');
        $this->ensureForeignKey('center_interest_payment_allocations', 'center_interest_settlement_id', 'center_interest_settlements', 'cipa_settlement_fk', 'cascade');
        $this->ensureForeignKey('center_interest_payment_allocations', 'center_budget_withdrawal_id', 'center_budget_withdrawals', 'cipa_return_fk', 'null');
        $this->ensureForeignKey('center_interest_payment_allocations', 'center_fund_credit_id', 'center_fund_credits', 'cipa_credit_fk', 'null');

        if (! Schema::hasTable('center_budget_withdrawal_acknowledgements')) {
            Schema::create('center_budget_withdrawal_acknowledgements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('center_budget_withdrawal_id');
                $table->unsignedBigInteger('responder_user_id');
                $table->string('responder_name');
                $table->string('responder_role', 40);
                $table->string('response', 20);
                $table->text('reason')->nullable();
                $table->timestamp('responded_at');
                $table->timestamps();
            });
        }
        $this->ensureIndex('center_budget_withdrawal_acknowledgements', ['center_id'], 'cbwa_center_idx');
        $this->ensureIndex('center_budget_withdrawal_acknowledgements', ['center_budget_withdrawal_id'], 'cbwa_return_idx');
        $this->ensureIndex('center_budget_withdrawal_acknowledgements', ['responder_user_id'], 'cbwa_user_idx');
        $this->ensureUnique('center_budget_withdrawal_acknowledgements', ['center_budget_withdrawal_id', 'responder_role'], 'cbwa_role_unique');
        $this->ensureForeignKey('center_budget_withdrawal_acknowledgements', 'center_id', 'centers', 'cbwa_center_fk', 'cascade');
        $this->ensureForeignKey('center_budget_withdrawal_acknowledgements', 'center_budget_withdrawal_id', 'center_budget_withdrawals', 'cbwa_return_fk', 'cascade');
        $this->ensureForeignKey('center_budget_withdrawal_acknowledgements', 'responder_user_id', 'users', 'cbwa_user_fk', 'restrict');
    }

    public function down(): void
    {
        Schema::dropIfExists('center_budget_withdrawal_acknowledgements');
        Schema::dropIfExists('center_interest_payment_allocations');
        if (Schema::hasTable('center_budget_withdrawals')) {
            Schema::table('center_budget_withdrawals', function (Blueprint $table) {
                if (Schema::hasColumn('center_budget_withdrawals', 'center_fund_credit_id')) {
                    $table->dropForeign('cbw_credit_fk');
                    $table->dropColumn('center_fund_credit_id');
                }
                if (Schema::hasColumn('center_budget_withdrawals', 'opening_principal')) {
                    $table->dropColumn('opening_principal');
                }
            });
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table) || $this->hasIndexNamed($table, $name) || $this->hasIndexOnColumns($table, $columns, false)) {
            return;
        }
        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
            $blueprint->index($columns, $name);
        });
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureUnique(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table) || $this->hasIndexNamed($table, $name) || $this->hasIndexOnColumns($table, $columns, true)) {
            return;
        }
        Schema::table($table, function (Blueprint $blueprint) use ($columns, $name): void {
            $blueprint->unique($columns, $name);
        });
    }

    private function ensureForeignKey(string $table, string $column, string $referencedTable, string $name, string $onDelete): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || $this->hasForeignKeyOnColumn($table, $column) || $this->hasForeignKeyNamed($table, $name)) {
            return;
        }
        Schema::table($table, function (Blueprint $blueprint) use ($column, $referencedTable, $name, $onDelete): void {
            $foreign = $blueprint->foreign($column, $name)->references('id')->on($referencedTable);
            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } elseif ($onDelete === 'null') {
                $foreign->nullOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }

    private function hasIndexNamed(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (strcasecmp((string) ($index['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndexOnColumns(string $table, array $columns, bool $uniqueOnly): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['primary'] ?? false) === true) {
                continue;
            }
            if ($uniqueOnly && ($index['unique'] ?? false) !== true) {
                continue;
            }
            if (array_map('strval', $index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyOnColumn(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (array_map('strval', $foreignKey['columns'] ?? []) === [$column]) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyNamed(string $table, string $name): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (strcasecmp((string) ($foreignKey['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }
};
