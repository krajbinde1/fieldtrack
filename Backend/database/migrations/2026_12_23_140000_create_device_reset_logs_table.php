<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureTable('device_reset_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reset_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_device_id', 64)->nullable();
            $table->string('reason', 64)->default('admin_reset');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('device_reset_logs');
    }
};
