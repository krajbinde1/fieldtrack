<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('center_wallets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->decimal('balance', 14, 2)->default(0);
            $table->decimal('low_balance_threshold', 14, 2)->default(5000);
            $table->string('status', 32)->default('active');
            $table->timestamps();
        });

        Schema::create('center_wallet_fund_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->string('payment_mode', 32);
            $table->string('payment_reference', 120)->nullable();
            $table->string('attachment_disk', 32)->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->text('remarks')->nullable();
            $table->string('status', 32)->default('posted');
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['center_id', 'payment_reference']);
        });

        Schema::create('center_wallet_fund_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('return_date');
            $table->string('payment_mode', 32);
            $table->string('payment_reference', 120)->nullable();
            $table->string('attachment_disk', 32)->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->text('remarks')->nullable();
            $table->string('status', 32)->default('pending');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('center_wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained('center_wallets')->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->string('transaction_number', 64)->unique();
            $table->date('transaction_date');
            $table->string('transaction_type', 64);
            $table->string('entry_type', 16);
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_before', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->string('particulars');
            $table->string('external_reference', 120)->nullable();
            $table->foreignId('expense_id')->nullable()->unique()->constrained('expense_claims')->restrictOnDelete();
            $table->foreignId('fund_transfer_id')->nullable()->unique()->constrained('center_wallet_fund_transfers')->restrictOnDelete();
            $table->foreignId('fund_return_id')->nullable()->unique()->constrained('center_wallet_fund_returns')->restrictOnDelete();
            $table->unsignedBigInteger('reversal_of_transaction_id')->nullable()->unique();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['center_id', 'transaction_date', 'id']);
            $table->foreign('reversal_of_transaction_id')->references('id')->on('center_wallet_transactions')->restrictOnDelete();
        });

        Schema::create('center_wallet_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->foreignId('transaction_id')->nullable()->unique()->constrained('center_wallet_transactions')->restrictOnDelete();
            $table->string('kind', 32);
            $table->string('entry_type', 16)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->date('transaction_date')->nullable();
            $table->text('reason');
            $table->string('status', 32);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('authorized_at')->nullable();
            $table->foreignId('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('executed_at')->nullable();
            $table->foreignId('reversal_transaction_id')->nullable()->unique()->constrained('center_wallet_transactions')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->string('payment_type', 32)->nullable()->after('payment_status');
            $table->unsignedBigInteger('wallet_transaction_id')->nullable()->unique()->after('payment_type');
            $table->string('wallet_settlement_status', 32)->nullable()->after('wallet_transaction_id');
            $table->timestamp('wallet_settled_at')->nullable()->after('wallet_settlement_status');
            $table->foreignId('wallet_confirmed_by')->nullable()->after('wallet_settled_at')->constrained('users')->nullOnDelete();
            $table->timestamp('wallet_confirmed_at')->nullable()->after('wallet_confirmed_by');
        });

        $now = now();
        foreach (DB::table('centers')->pluck('id') as $centerId) {
            DB::table('center_wallets')->insertOrIgnore([
                'center_id' => $centerId,
                'opening_balance' => 0,
                'balance' => 0,
                'low_balance_threshold' => 5000,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('wallet_confirmed_by');
            $table->dropColumn([
                'payment_type',
                'wallet_transaction_id',
                'wallet_settlement_status',
                'wallet_settled_at',
                'wallet_confirmed_at',
            ]);
        });

        Schema::dropIfExists('center_wallet_reversals');
        Schema::dropIfExists('center_wallet_transactions');
        Schema::dropIfExists('center_wallet_fund_returns');
        Schema::dropIfExists('center_wallet_fund_transfers');
        Schema::dropIfExists('center_wallets');
    }
};
