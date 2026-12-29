<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            $table->date('actual_paid_date')->nullable()->after('final_approved_at');
            $table->timestamp('paid_date_verified_at')->nullable()->after('actual_paid_date');
            $table->foreignId('paid_date_verified_by')->nullable()->after('paid_date_verified_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('expense_paid_date_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->date('previous_paid_date')->nullable();
            $table->date('actual_paid_date');
            $table->string('reason', 1000);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at');
            $table->index(['expense_claim_id', 'updated_at']);
        });

        Schema::create('expense_interest_rates', function (Blueprint $table) {
            $table->id();
            $table->decimal('monthly_rate', 8, 4);
            $table->date('effective_date');
            $table->string('reason', 1000);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('effective_date');
        });

        DB::table('expense_interest_rates')->insert([
            'monthly_rate' => '2.0000',
            'effective_date' => '2000-01-01',
            'reason' => 'Default monthly simple interest rate.',
            'changed_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('center_incomes', function (Blueprint $table) {
            $table->string('idempotency_key', 80)->nullable()->unique();
        });

        Schema::create('income_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->date('effective_date');
            $table->string('mode', 20);
            $table->decimal('total_amount', 14, 2);
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['center_id', 'effective_date']);
        });

        Schema::create('income_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('income_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('center_income_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('effective_date');
            $table->timestamps();
            $table->unique(['income_adjustment_id', 'expense_claim_id'], 'income_adj_lines_adj_claim_unique');
            $table->index(['expense_claim_id', 'effective_date'], 'income_adj_lines_claim_date_index');
            $table->index(['center_income_id', 'effective_date'], 'income_adj_lines_income_date_index');
        });

        Schema::create('income_adjustment_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('income_adjustment_line_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('effective_date');
            $table->string('reason', 1000);
            $table->string('status', 20);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
            $table->index(['income_adjustment_line_id', 'status'], 'income_adj_rev_line_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_adjustment_reversals');
        Schema::dropIfExists('income_adjustment_lines');
        Schema::dropIfExists('income_adjustments');
        Schema::table('center_incomes', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
        Schema::dropIfExists('expense_interest_rates');
        Schema::dropIfExists('expense_paid_date_audits');
        Schema::table('expense_claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_date_verified_by');
            $table->dropColumn(['actual_paid_date', 'paid_date_verified_at']);
        });
    }
};
