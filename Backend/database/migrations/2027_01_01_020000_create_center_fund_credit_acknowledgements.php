<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'center_fund_credit_acknowledgements';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('center_id');
                $table->unsignedBigInteger('center_fund_credit_id');
                $table->unsignedBigInteger('responder_user_id');
                $table->string('responder_name');
                $table->string('responder_role', 40);
                $table->string('response', 20);
                $table->text('reason')->nullable();
                $table->timestamp('responded_at');
                $table->timestamps();
            });
        }

        $this->ensureColumns();
        $this->ensureIndexes();
        $this->ensureForeignKeys();
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }

    private function ensureColumns(): void
    {
        $columns = [
            'center_id' => fn (Blueprint $table) => $table->unsignedBigInteger('center_id'),
            'center_fund_credit_id' => fn (Blueprint $table) => $table->unsignedBigInteger('center_fund_credit_id'),
            'responder_user_id' => fn (Blueprint $table) => $table->unsignedBigInteger('responder_user_id'),
            'responder_name' => fn (Blueprint $table) => $table->string('responder_name'),
            'responder_role' => fn (Blueprint $table) => $table->string('responder_role', 40),
            'response' => fn (Blueprint $table) => $table->string('response', 20),
            'reason' => fn (Blueprint $table) => $table->text('reason')->nullable(),
            'responded_at' => fn (Blueprint $table) => $table->timestamp('responded_at'),
            'created_at' => fn (Blueprint $table) => $table->timestamp('created_at')->nullable(),
            'updated_at' => fn (Blueprint $table) => $table->timestamp('updated_at')->nullable(),
        ];

        foreach ($columns as $column => $definition) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                continue;
            }

            Schema::table(self::TABLE, function (Blueprint $table) use ($definition): void {
                $definition($table);
            });
        }
    }

    private function ensureIndexes(): void
    {
        $this->ensureIndex(['center_id'], 'cfca_center_idx');
        $this->ensureIndex(['center_fund_credit_id'], 'cfca_credit_idx');
        $this->ensureIndex(['responder_user_id'], 'cfca_user_idx');
        $this->ensureIndex(['response'], 'cfca_status_idx');
        $this->ensureUnique(['center_fund_credit_id', 'responder_role'], 'cfca_role_unique', [
            'fund_credit_ack_role_unique',
        ]);
    }

    private function ensureForeignKeys(): void
    {
        $this->ensureForeignKey('center_id', 'centers', 'cfca_center_fk', 'cascade');
        $this->ensureForeignKey('center_fund_credit_id', 'center_fund_credits', 'cfca_credit_fk', 'cascade');
        $this->ensureForeignKey('responder_user_id', 'users', 'cfca_user_fk', 'restrict');
    }

    /**
     * @param  list<string>  $columns
     */
    private function ensureIndex(array $columns, string $name): void
    {
        if ($this->hasIndexNamed($name) || $this->hasIndexOnColumns($columns, false)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($columns, $name): void {
            $table->index($columns, $name);
        });
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $legacyNames
     */
    private function ensureUnique(array $columns, string $name, array $legacyNames = []): void
    {
        if ($this->hasIndexNamed($name) || $this->hasIndexOnColumns($columns, true)) {
            return;
        }

        foreach ($legacyNames as $legacyName) {
            if ($this->hasIndexNamed($legacyName)) {
                return;
            }
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($columns, $name): void {
            $table->unique($columns, $name);
        });
    }

    private function ensureForeignKey(string $column, string $referencedTable, string $name, string $onDelete): void
    {
        if (! Schema::hasColumn(self::TABLE, $column) || $this->hasForeignKeyOnColumn($column) || $this->hasForeignKeyNamed($name)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($column, $referencedTable, $name, $onDelete): void {
            $foreign = $table->foreign($column, $name)->references('id')->on($referencedTable);
            if ($onDelete === 'cascade') {
                $foreign->cascadeOnDelete();
            } else {
                $foreign->restrictOnDelete();
            }
        });
    }

    private function hasIndexNamed(string $name): bool
    {
        foreach (Schema::getIndexes(self::TABLE) as $index) {
            if (strcasecmp((string) ($index['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndexOnColumns(array $columns, bool $uniqueOnly): bool
    {
        foreach (Schema::getIndexes(self::TABLE) as $index) {
            if (($index['primary'] ?? false) === true) {
                continue;
            }
            if ($uniqueOnly && ($index['unique'] ?? false) !== true) {
                continue;
            }

            $indexColumns = array_map('strval', $index['columns'] ?? []);
            if ($indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyOnColumn(string $column): bool
    {
        foreach (Schema::getForeignKeys(self::TABLE) as $foreignKey) {
            $columns = array_map('strval', $foreignKey['columns'] ?? []);
            if ($columns === [$column]) {
                return true;
            }
        }

        return false;
    }

    private function hasForeignKeyNamed(string $name): bool
    {
        foreach (Schema::getForeignKeys(self::TABLE) as $foreignKey) {
            if (strcasecmp((string) ($foreignKey['name'] ?? ''), $name) === 0) {
                return true;
            }
        }

        return false;
    }
};
