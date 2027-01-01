<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureTable('expense_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 64);
            $table->string('stage_label', 120);
            $table->timestamp('sent_at');
            $table->foreignId('app_notification_id')->nullable()->constrained('app_notifications')->nullOnDelete();
            $table->timestamps();
            $table->index(['expense_claim_id', 'stage', 'sent_at'], 'expense_reminders_claim_stage_sent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_reminders');
    }
};
