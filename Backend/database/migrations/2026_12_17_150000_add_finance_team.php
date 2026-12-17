<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('center_finance_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['center_id', 'user_id']);
        });

        Schema::table('expense_payments', function (Blueprint $table) {
            $table->foreignId('center_id')->nullable()->after('expense_claim_id')->constrained()->nullOnDelete();
            $table->timestamp('paid_at')->nullable()->after('paid_on');
            $table->string('attachment_disk')->nullable()->after('paid_by_name');
            $table->string('attachment_path')->nullable()->after('attachment_disk');
            $table->string('attachment_name')->nullable()->after('attachment_path');
        });
    }

    public function down(): void
    {
        Schema::table('expense_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('center_id');
            $table->dropColumn(['paid_at', 'attachment_disk', 'attachment_path', 'attachment_name']);
        });

        Schema::dropIfExists('center_finance_assignments');
    }
};
