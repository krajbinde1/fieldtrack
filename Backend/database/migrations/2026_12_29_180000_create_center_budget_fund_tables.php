<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('center_budget_settings', function (Blueprint $table) {
            $table->id();
            $table->date('cutover_date');
            $table->timestamp('expense_interest_disabled_at')->nullable();
            $table->boolean('budget_enforcement_enabled')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('center_budget_settings')->insert([
            'cutover_date' => now('Asia/Kolkata')->toDateString(),
            'expense_interest_disabled_at' => now(),
            'budget_enforcement_enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('center_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('opening_available_budget', 14, 2)->default(0);
            $table->decimal('opening_principal', 14, 2)->default(0);
            $table->decimal('opening_accrued_interest', 14, 2)->default(0);
            $table->date('opening_as_of')->nullable();
            $table->string('opening_status', 30)->default('unverified');
            $table->timestamp('opening_verified_at')->nullable();
            $table->foreignId('opening_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('activation_note', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('fund_raise_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 40);
            $table->decimal('requested_amount', 14, 2);
            $table->decimal('recommended_amount', 14, 2)->nullable();
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->decimal('credited_amount', 14, 2)->default(0);
            $table->string('reason', 1000);
            $table->string('coordinator_remarks', 1000)->nullable();
            $table->string('director_remarks', 1000)->nullable();
            $table->json('required_director_user_ids')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('coordinator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_to_director_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
            $table->index(['center_id', 'status']);
        });

        Schema::create('fund_raise_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fund_raise_request_id')->constrained()->cascadeOnDelete();
            $table->string('action', 60);
            $table->decimal('requested_amount', 14, 2)->nullable();
            $table->decimal('recommended_amount', 14, 2)->nullable();
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->decimal('credited_amount', 14, 2)->nullable();
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acted_at');
            $table->timestamps();
        });

        Schema::create('fund_raise_director_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fund_raise_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('director_user_id')->constrained('users');
            $table->string('action', 20);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->string('remarks', 1000)->nullable();
            $table->timestamp('acted_at');
            $table->timestamps();
            $table->unique(['fund_raise_request_id', 'director_user_id'], 'fund_raise_director_unique');
        });

        Schema::create('center_fund_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fund_raise_request_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->decimal('amount', 14, 2);
            $table->decimal('remaining_principal', 14, 2);
            $table->date('credited_on');
            $table->string('utr', 120);
            $table->string('remarks', 1000)->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('credited_by')->constrained('users');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['center_id', 'credited_on']);
        });

        Schema::create('center_budget_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('status', 20)->default('active');
            $table->timestamp('reserved_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamp('utilized_at')->nullable();
            $table->timestamps();
            $table->index(['center_id', 'status']);
        });

        Schema::create('budget_withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 40);
            $table->decimal('requested_amount', 14, 2);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->string('reason', 1000);
            $table->string('director_remarks', 1000)->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
            $table->index(['center_id', 'status']);
        });

        Schema::create('center_budget_withdrawals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('budget_withdrawal_request_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->decimal('amount', 14, 2);
            $table->decimal('principal_repaid', 14, 2);
            $table->decimal('surplus_returned', 14, 2)->default(0);
            $table->date('withdrawn_on');
            $table->string('utr', 120);
            $table->string('remarks', 1000)->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('executed_by')->constrained('users');
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('center_principal_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('center_budget_withdrawal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('center_fund_credit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('repaid_on');
            $table->boolean('opening_principal')->default(false);
            $table->timestamps();
        });

        Schema::create('center_budget_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            $table->string('transaction_type', 40);
            $table->string('reference', 60);
            $table->string('description', 500);
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->decimal('running_balance', 14, 2);
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['center_id', 'entry_date', 'id']);
        });

        Schema::create('center_principal_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            $table->string('transaction_type', 40);
            $table->string('reference', 60);
            $table->decimal('credit_amount', 14, 2)->default(0);
            $table->decimal('repayment_amount', 14, 2)->default(0);
            $table->decimal('outstanding_principal', 14, 2);
            $table->decimal('monthly_rate', 8, 4)->default(2);
            $table->unsignedInteger('interest_days')->default(0);
            $table->decimal('accrued_interest', 14, 2)->default(0);
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamps();
            $table->index(['center_id', 'entry_date', 'id']);
        });

        Schema::create('center_interest_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->decimal('amount', 14, 2);
            $table->date('settled_on');
            $table->string('utr', 120)->nullable();
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('center_budget_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('status', 20)->default('requested');
            $table->string('reason', 1000);
            $table->foreignId('requested_by')->constrained('users');
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('center_budget_reversals');
        Schema::dropIfExists('center_interest_settlements');
        Schema::dropIfExists('center_principal_ledger_entries');
        Schema::dropIfExists('center_budget_ledger_entries');
        Schema::dropIfExists('center_principal_repayments');
        Schema::dropIfExists('center_budget_withdrawals');
        Schema::dropIfExists('budget_withdrawal_requests');
        Schema::dropIfExists('center_budget_reservations');
        Schema::dropIfExists('center_fund_credits');
        Schema::dropIfExists('fund_raise_director_approvals');
        Schema::dropIfExists('fund_raise_request_events');
        Schema::dropIfExists('fund_raise_requests');
        Schema::dropIfExists('center_budgets');
        Schema::dropIfExists('center_budget_settings');
    }
};
