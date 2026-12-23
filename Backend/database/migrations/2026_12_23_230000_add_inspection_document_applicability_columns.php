<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('inspection_document_verifications', function (Blueprint $table): void {
            $table->string('auto_status', 30)->nullable();
            $table->string('applicability_reason', 80)->nullable();
            $table->string('applicability_scope', 20)->nullable();
        });
    }

    public function down(): void
    {
        // Non-destructive: historical document verification rows are preserved.
    }
};
