<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->unsignedInteger('content_revision')->default(0);
        });

        Schema::create('expense_item_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_item_id')->constrained('expense_items')->cascadeOnDelete();
            $table->string('disk');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime')->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['expense_item_id', 'sort_order'], 'eia_item_sort_idx');
        });

        Schema::create('expense_claim_edits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('changes');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['expense_claim_id', 'id'], 'ece_claim_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claim_edits');
        Schema::dropIfExists('expense_item_attachments');
        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->dropColumn('content_revision');
        });
    }
};
