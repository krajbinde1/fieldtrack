<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('center_budget_withdrawals', function (Blueprint $table) {
            if (! Schema::hasColumn('center_budget_withdrawals', 'interest_paid')) {
                $table->decimal('interest_paid', 14, 2)->default(0)->after('principal_repaid');
            }
            if (! Schema::hasColumn('center_budget_withdrawals', 'interest_settlement_id')) {
                $table->foreignId('interest_settlement_id')->nullable()->after('interest_paid')->constrained('center_interest_settlements')->nullOnDelete();
            }
        });

        Schema::table('center_interest_settlements', function (Blueprint $table) {
            if (! Schema::hasColumn('center_interest_settlements', 'center_budget_withdrawal_id')) {
                $table->foreignId('center_budget_withdrawal_id')->nullable()->after('center_id')->constrained('center_budget_withdrawals')->nullOnDelete();
            }
            if (! Schema::hasColumn('center_interest_settlements', 'reversed_at')) {
                $table->timestamp('reversed_at')->nullable()->after('recorded_by');
            }
        });

        Schema::table('center_principal_repayments', function (Blueprint $table) {
            if (! Schema::hasColumn('center_principal_repayments', 'reversed_at')) {
                $table->timestamp('reversed_at')->nullable()->after('opening_principal');
            }
        });
    }

    public function down(): void
    {
        Schema::table('center_principal_repayments', function (Blueprint $table) {
            if (Schema::hasColumn('center_principal_repayments', 'reversed_at')) {
                $table->dropColumn('reversed_at');
            }
        });

        Schema::table('center_interest_settlements', function (Blueprint $table) {
            if (Schema::hasColumn('center_interest_settlements', 'center_budget_withdrawal_id')) {
                $table->dropConstrainedForeignId('center_budget_withdrawal_id');
            }
            if (Schema::hasColumn('center_interest_settlements', 'reversed_at')) {
                $table->dropColumn('reversed_at');
            }
        });

        Schema::table('center_budget_withdrawals', function (Blueprint $table) {
            if (Schema::hasColumn('center_budget_withdrawals', 'interest_settlement_id')) {
                $table->dropConstrainedForeignId('interest_settlement_id');
            }
            if (Schema::hasColumn('center_budget_withdrawals', 'interest_paid')) {
                $table->dropColumn('interest_paid');
            }
        });
    }
};
