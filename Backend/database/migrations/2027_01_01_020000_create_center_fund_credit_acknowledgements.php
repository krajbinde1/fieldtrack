<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('center_fund_credit_acknowledgements')) {
            return;
        }

        Schema::create('center_fund_credit_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('center_fund_credit_id')->constrained('center_fund_credits')->cascadeOnDelete();
            $table->foreignId('responder_user_id')->constrained('users')->restrictOnDelete();
            $table->string('responder_name');
            $table->string('responder_role', 40);
            $table->string('response', 20);
            $table->text('reason')->nullable();
            $table->timestamp('responded_at');
            $table->timestamps();
            $table->unique(['center_fund_credit_id', 'responder_role'], 'fund_credit_ack_role_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('center_fund_credit_acknowledgements');
    }
};
