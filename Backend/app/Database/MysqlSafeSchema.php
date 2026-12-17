<?php

namespace App\Database;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Creates or completes tables without dropping, truncating, or rewriting existing rows.
 * MySQL and MariaDB reject identifiers longer than 64 characters.
 */
class MysqlSafeSchema
{
    public static function ensureTable(string $table, Closure $define): void
    {
        $blueprint = self::blueprint($table, $define);
        self::assertBlueprintIdentifiers($table, $blueprint);

        if (! Schema::hasTable($table)) {
            Schema::create($table, $define);

            return;
        }

        self::addMissingColumns($table, $blueprint);
        self::addMissingIndexes($table, $blueprint);
        self::addMissingForeignKeys($table, $blueprint);
    }

    public static function ensureColumns(string $table, Closure $define): void
    {
        if (! Schema::hasTable($table)) {
            throw new RuntimeException("Required table [{$table}] is missing. No rows were changed.");
        }

        $blueprint = self::blueprint($table, $define);
        self::assertBlueprintIdentifiers($table, $blueprint);
        self::addMissingColumns($table, $blueprint);
        self::addMissingIndexes($table, $blueprint);
        self::addMissingForeignKeys($table, $blueprint);
    }

    private static function blueprint(string $table, Closure $define): Blueprint
    {
        $blueprint = new class(Schema::getConnection(), $table, $define) extends Blueprint
        {
            public function revealFluentIndexes(): void
            {
                $this->addFluentIndexes();
            }
        };
        $blueprint->revealFluentIndexes();

        return $blueprint;
    }

    private static function assertBlueprintIdentifiers(string $table, Blueprint $blueprint): void
    {
        foreach ($blueprint->getColumns() as $column) {
            self::assertIdentifier($table.'.'.$column->name, (string) $column->name);
        }

        foreach ($blueprint->getCommands() as $command) {
            $name = $command->index ?? null;
            if (is_string($name) && $name !== '') {
                self::assertIdentifier($table.' '.$command->name, $name);
            }
        }
    }

    private static function assertIdentifier(string $context, string $name): void
    {
        if (strlen($name) > 64) {
            throw new RuntimeException(
                "MySQL identifier [{$name}] for {$context} is ".strlen($name).' characters. The limit is 64. No rows were changed.'
            );
        }
    }

    private static function addMissingColumns(string $table, Blueprint $blueprint): void
    {
        $existing = Schema::getColumnListing($table);
        $missing = [];

        foreach ($blueprint->getColumns() as $column) {
            if (! in_array($column->name, $existing, true)) {
                $missing[] = $column;
            }
        }

        if ($missing === []) {
            return;
        }

        $populated = DB::table($table)->exists();

        foreach ($missing as $column) {
            $attributes = $column->getAttributes();
            $nullable = (bool) ($attributes['nullable'] ?? false);
            $hasDefault = array_key_exists('default', $attributes) && $attributes['default'] !== null;
            $autoIncrement = (bool) ($attributes['autoIncrement'] ?? false);

            if ($populated && ! $nullable && ! $hasDefault && ! $autoIncrement) {
                throw new RuntimeException(
                    "Cannot add required column [{$table}.{$column->name}] because the table already has rows and the column has no default. No rows were changed."
                );
            }
        }

        Schema::table($table, function (Blueprint $blueprint) use ($missing): void {
            foreach ($missing as $column) {
                $attributes = array_filter(
                    $column->getAttributes(),
                    static fn ($value) => $value !== null,
                );
                $type = $attributes['type'];
                $name = $attributes['name'];
                unset($attributes['type'], $attributes['name']);
                $blueprint->addColumn($type, $name, $attributes);
            }
        });
    }

    private static function addMissingIndexes(string $table, Blueprint $blueprint): void
    {
        foreach ($blueprint->getCommands() as $command) {
            if (! in_array($command->name, ['primary', 'unique', 'index'], true)) {
                continue;
            }

            $columns = self::names($command->columns);
            $type = $command->name === 'index' ? null : $command->name;

            if (Schema::hasIndex($table, $columns, $type) || Schema::hasIndex($table, (string) $command->index)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($command, $columns): void {
                match ($command->name) {
                    'primary' => $blueprint->primary($columns, $command->index),
                    'unique' => $blueprint->unique($columns, $command->index),
                    default => $blueprint->index($columns, $command->index),
                };
            });
        }
    }

    private static function addMissingForeignKeys(string $table, Blueprint $blueprint): void
    {
        $existing = Schema::getForeignKeys($table);

        foreach ($blueprint->getCommands() as $command) {
            if ($command->name !== 'foreign') {
                continue;
            }

            $columns = self::names($command->columns);
            $referencedTable = (string) $command->on;

            foreach ($existing as $foreignKey) {
                if (self::names($foreignKey['columns']) === $columns && $foreignKey['foreign_table'] === $referencedTable) {
                    continue 2;
                }
            }

            Schema::table($table, function (Blueprint $blueprint) use ($command, $columns): void {
                $foreign = $blueprint->foreign($columns, $command->index)
                    ->references($command->references)
                    ->on($command->on);

                if (is_string($command->onDelete) && $command->onDelete !== '') {
                    $foreign->onDelete($command->onDelete);
                }

                if (is_string($command->onUpdate) && $command->onUpdate !== '') {
                    $foreign->onUpdate($command->onUpdate);
                }
            });
        }
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $columns): array
    {
        return array_map(static fn ($column) => (string) $column, array_values((array) $columns));
    }
}
