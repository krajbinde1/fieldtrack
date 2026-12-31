<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->string('utr', 120)->nullable()->change();
        });

        Schema::table('center_budget_withdrawals', function (Blueprint $table) {
            $table->string('utr', 120)->nullable()->change();
            if (! Schema::hasColumn('center_budget_withdrawals', 'payment_mode')) {
                $table->string('payment_mode', 40)->nullable()->after('withdrawn_on');
            }
        });

        Schema::table('center_incomes', function (Blueprint $table) {
            if (! Schema::hasColumn('center_incomes', 'payment_mode')) {
                $table->string('payment_mode', 40)->nullable()->after('category');
            }
        });

        $this->addReferenceChecks();
    }

    public function down(): void
    {
        $this->dropReferenceChecks();

        Schema::table('center_incomes', function (Blueprint $table) {
            if (Schema::hasColumn('center_incomes', 'payment_mode')) {
                $table->dropColumn('payment_mode');
            }
        });

        Schema::table('center_budget_withdrawals', function (Blueprint $table) {
            if (Schema::hasColumn('center_budget_withdrawals', 'payment_mode')) {
                $table->dropColumn('payment_mode');
            }
            $table->string('utr', 120)->nullable(false)->change();
        });

        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->string('utr', 120)->nullable(false)->change();
        });
    }

    private function addReferenceChecks(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            return;
        }

        $creditCheck = "(payment_mode = 'cash' OR utr IS NOT NULL)";
        $withdrawalCheck = "(payment_mode = 'cash' OR payment_mode IS NULL OR utr IS NOT NULL)";
        $incomeCheck = "(payment_mode = 'cash' OR payment_mode IS NULL OR reference IS NOT NULL)";

        if ($driver === 'sqlite') {
            DB::unprepared("
                CREATE TRIGGER center_fund_credits_utr_required_unless_cash_insert
                BEFORE INSERT ON center_fund_credits
                FOR EACH ROW
                WHEN NEW.payment_mode IS NOT 'cash' AND (NEW.utr IS NULL OR NEW.utr = '')
                BEGIN
                    SELECT RAISE(ABORT, 'UTR is required unless payment mode is cash');
                END;
                CREATE TRIGGER center_fund_credits_utr_required_unless_cash_update
                BEFORE UPDATE ON center_fund_credits
                FOR EACH ROW
                WHEN NEW.payment_mode IS NOT 'cash' AND (NEW.utr IS NULL OR NEW.utr = '')
                BEGIN
                    SELECT RAISE(ABORT, 'UTR is required unless payment mode is cash');
                END;
                CREATE TRIGGER center_budget_withdrawals_utr_required_unless_cash_insert
                BEFORE INSERT ON center_budget_withdrawals
                FOR EACH ROW
                WHEN NEW.payment_mode IS NOT NULL AND NEW.payment_mode IS NOT 'cash' AND (NEW.utr IS NULL OR NEW.utr = '')
                BEGIN
                    SELECT RAISE(ABORT, 'UTR is required unless payment mode is cash');
                END;
                CREATE TRIGGER center_incomes_reference_required_unless_cash_insert
                BEFORE INSERT ON center_incomes
                FOR EACH ROW
                WHEN NEW.payment_mode IS NOT NULL AND NEW.payment_mode IS NOT 'cash' AND (NEW.reference IS NULL OR NEW.reference = '')
                BEGIN
                    SELECT RAISE(ABORT, 'Reference is required unless payment mode is cash');
                END;
            ");

            return;
        }

        DB::statement('ALTER TABLE center_fund_credits ADD CONSTRAINT center_fund_credits_utr_required_unless_cash CHECK '.$creditCheck);
        DB::statement('ALTER TABLE center_budget_withdrawals ADD CONSTRAINT center_budget_withdrawals_utr_required_unless_cash CHECK '.$withdrawalCheck);
        DB::statement('ALTER TABLE center_incomes ADD CONSTRAINT center_incomes_reference_required_unless_cash CHECK '.$incomeCheck);
    }

    private function dropReferenceChecks(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::unprepared('
                DROP TRIGGER IF EXISTS center_fund_credits_utr_required_unless_cash_insert;
                DROP TRIGGER IF EXISTS center_fund_credits_utr_required_unless_cash_update;
                DROP TRIGGER IF EXISTS center_budget_withdrawals_utr_required_unless_cash_insert;
                DROP TRIGGER IF EXISTS center_incomes_reference_required_unless_cash_insert;
            ');

            return;
        }
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::statement('ALTER TABLE center_fund_credits DROP CHECK center_fund_credits_utr_required_unless_cash');
        DB::statement('ALTER TABLE center_budget_withdrawals DROP CHECK center_budget_withdrawals_utr_required_unless_cash');
        DB::statement('ALTER TABLE center_incomes DROP CHECK center_incomes_reference_required_unless_cash');
    }
};
