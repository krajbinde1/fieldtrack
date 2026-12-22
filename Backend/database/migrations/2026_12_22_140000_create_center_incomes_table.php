<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('center_incomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('income_date');
            $table->string('category', 120);
            $table->string('reference', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 32)->default('verified');
            $table->json('documents')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['center_id', 'income_date']);
            $table->index(['center_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('center_incomes');
    }
};