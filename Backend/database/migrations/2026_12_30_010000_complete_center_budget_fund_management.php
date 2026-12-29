<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('center_budget_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('center_budget_settings', 'monthly_rate')) {
                $table->decimal('monthly_rate', 8, 4)->default(2);
            }
        });

        Schema::create('center_direct_fund_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->string('reference', 40)->unique();
            $table->string('status', 40)->default('authorized');
            $table->decimal('amount', 14, 2);
            $table->decimal('credited_amount', 14, 2)->default(0);
            $table->string('reason', 1000);
            $table->string('remarks', 1000)->nullable();
            $table->foreignId('authorized_by')->constrained('users');
            $table->timestamp('authorized_at');
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
            $table->index(['center_id', 'status']);
        });

        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->dropForeign(['fund_raise_request_id']);
        });

        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->unsignedBigInteger('fund_raise_request_id')->nullable()->change();
            $table->foreign('fund_raise_request_id')->references('id')->on('fund_raise_requests')->nullOnDelete();
            $table->foreignId('direct_fund_authorization_id')->nullable()->after('fund_raise_request_id')->constrained('center_direct_fund_authorizations')->nullOnDelete();
            $table->string('payment_mode', 40)->nullable()->after('credited_on');
            $table->string('document_disk', 40)->nullable();
            $table->string('document_path', 255)->nullable();
            $table->string('document_name', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('direct_fund_authorization_id');
            $table->dropColumn(['payment_mode', 'document_disk', 'document_path', 'document_name']);
            $table->dropForeign(['fund_raise_request_id']);
        });

        Schema::table('center_fund_credits', function (Blueprint $table) {
            $table->unsignedBigInteger('fund_raise_request_id')->nullable(false)->change();
            $table->foreign('fund_raise_request_id')->references('id')->on('fund_raise_requests')->cascadeOnDelete();
        });

        Schema::dropIfExists('center_direct_fund_authorizations');

        Schema::table('center_budget_settings', function (Blueprint $table) {
            if (Schema::hasColumn('center_budget_settings', 'monthly_rate')) {
                $table->dropColumn('monthly_rate');
            }
        });
    }
};
