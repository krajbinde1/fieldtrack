<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('employees', function (Blueprint $table): void {
            $table->string('salary_type', 32)->nullable()->after('salary');
            $table->boolean('salary_review_required')->default(false)->after('salary_type');
        });

        MysqlSafeSchema::ensureColumns('users', function (Blueprint $table): void {
            $table->string('profile_photo_path')->nullable()->after('role');
        });

        MysqlSafeSchema::ensureColumns('employee_salary_structures', function (Blueprint $table): void {
            $table->json('fixed_deductions')->nullable()->after('components');
            $table->decimal('net_monthly', 14, 2)->nullable()->after('monthly_gross');
        });

        MysqlSafeSchema::ensureTable('holiday_masters', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->date('holiday_date');
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('scope', 32)->default('organization');
            $table->string('state', 64)->nullable();
            $table->foreignId('scheme_id')->nullable()->constrained('schemes')->nullOnDelete();
            $table->foreignId('center_id')->nullable()->constrained('centers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['holiday_date', 'scope', 'center_id', 'scheme_id'], 'holiday_masters_scope_unique');
        });

        if (Schema::hasTable('employee_salary_structures') && Schema::hasColumn('employees', 'salary_type')) {
            $salariedIds = DB::table('employee_salary_structures')->distinct()->pluck('employee_id');
            if ($salariedIds->isNotEmpty()) {
                DB::table('employees')
                    ->whereIn('id', $salariedIds)
                    ->whereNull('salary_type')
                    ->update(['salary_type' => 'salaried', 'salary_review_required' => false]);
            }

            DB::table('employees')
                ->whereNull('salary_type')
                ->update(['salary_review_required' => true]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('holiday_masters');
    }
};
