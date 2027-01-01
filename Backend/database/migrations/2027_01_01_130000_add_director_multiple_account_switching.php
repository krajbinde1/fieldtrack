<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('users', function (Blueprint $table): void {
            $table->boolean('allow_multiple_accounts')->default(false);
            $table->foreignId('authorized_finance_user_id')->nullable()->constrained('users')->nullOnDelete();
        });

        MysqlSafeSchema::ensureTable('mobile_account_audits', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 64);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('director_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('finance_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('context')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_account_audits');

        if (Schema::hasColumn('users', 'authorized_finance_user_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('authorized_finance_user_id');
            });
        }

        if (Schema::hasColumn('users', 'allow_multiple_accounts')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('allow_multiple_accounts');
            });
        }
    }
};
