<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('inspection_evidence', function (Blueprint $table): void {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('location_accuracy', 8, 2)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->string('client_upload_id', 80)->nullable();
            $table->foreignId('center_id')->nullable()->constrained('centers')->nullOnDelete();
            $table->string('question_code', 20)->nullable();
        });
    }

    public function down(): void
    {
        // Historical evidence metadata is preserved.
    }
};
