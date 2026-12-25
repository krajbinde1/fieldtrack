<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureTable('domain_lab_equipment', function (Blueprint $table): void {
            $table->id();
            $table->string('job_role', 160);
            $table->string('qp_code', 60)->nullable();
            $table->string('equipment_name', 180);
            $table->string('specification', 500)->nullable();
            $table->unsignedInteger('required_quantity');
            $table->string('unit', 40)->default('Nos');
            $table->unsignedInteger('training_capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['job_role', 'qp_code', 'is_active'], 'domain_lab_eq_role_idx');
        });

        MysqlSafeSchema::ensureColumns('assets', function (Blueprint $table): void {
            $table->foreignId('domain_lab_equipment_id')->nullable()->constrained('domain_lab_equipment')->nullOnDelete();
            $table->string('job_role', 160)->nullable();
            $table->string('qp_code', 60)->nullable();
            $table->string('unit', 40)->nullable();
            $table->timestamp('last_verified_at')->nullable();
        });

        if (Schema::hasTable('assets') && Schema::hasColumn('assets', 'domain_lab_equipment_id')) {
            Schema::table('assets', function (Blueprint $table): void {
                $table->unique(['center_id', 'domain_lab_equipment_id'], 'assets_center_domain_lab_unique');
            });
        }

        MysqlSafeSchema::ensureColumns('asset_stock_verifications', function (Blueprint $table): void {
            $table->timestamp('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        // Historical asset rows stay in place. New columns and tables are retained.
    }
};
