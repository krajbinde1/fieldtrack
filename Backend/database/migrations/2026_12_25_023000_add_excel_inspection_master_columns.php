<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('inspection_parameters', function (Blueprint $table): void {
            $table->string('checklist_id', 20)->nullable();
            $table->string('item_number', 40)->nullable();
            $table->text('required_standard_mr')->nullable();
            $table->string('response_type', 80)->nullable();
            $table->text('source_note')->nullable();
            $table->boolean('allows_na')->default(false);
            $table->boolean('allows_partial')->default(false);
            $table->boolean('negative_question')->default(false);
            $table->boolean('scoring_hold')->default(false);
            $table->boolean('requires_details')->default(false);
            $table->boolean('requires_yes_no')->default(true);
            $table->string('repeat_scope', 30)->nullable();
            $table->json('selection_options')->nullable();
        });
    }

    public function down(): void
    {
        // Non-destructive: historical inspection parameters and answers are preserved.
    }
};
