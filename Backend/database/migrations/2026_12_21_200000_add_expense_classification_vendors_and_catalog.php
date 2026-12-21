<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_category_catalog', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('label', 120);
            $table->string('classification', 32);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('vendors', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 12)->nullable();
            $table->string('bank_account_holder')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_ifsc', 16)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['name', 'is_active']);
        });

        Schema::create('vendor_centers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['vendor_id', 'center_id']);
        });

        Schema::create('vendor_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('changes')->nullable();
            $table->timestamps();
        });

        Schema::table('expense_claims', function (Blueprint $table): void {
            if (! Schema::hasColumn('expense_claims', 'expense_classification')) {
                $table->string('expense_classification', 32)->nullable()->after('payment_type');
            }
            if (! Schema::hasColumn('expense_claims', 'vendor_id')) {
                $table->foreignId('vendor_id')->nullable()->after('expense_classification')->constrained('vendors')->nullOnDelete();
            }
        });

        (new \Database\Seeders\ExpenseCategoryCatalogSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $table): void {
            if (Schema::hasColumn('expense_claims', 'vendor_id')) {
                $table->dropConstrainedForeignId('vendor_id');
            }
            if (Schema::hasColumn('expense_claims', 'expense_classification')) {
                $table->dropColumn('expense_classification');
            }
        });

        Schema::dropIfExists('vendor_audit_logs');
        Schema::dropIfExists('vendor_centers');
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('expense_category_catalog');
    }
};