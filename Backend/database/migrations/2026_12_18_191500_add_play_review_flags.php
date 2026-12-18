<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('users', function (Blueprint $table): void {
            $table->boolean('is_play_review')->default(false);
        });

        MysqlSafeSchema::ensureColumns('centers', function (Blueprint $table): void {
            $table->boolean('is_play_review')->default(false);
        });
    }

    public function down(): void
    {
        // The columns are unused when false. Leave them in place so a rollback
        // does not rewrite existing account rows.
    }
};
