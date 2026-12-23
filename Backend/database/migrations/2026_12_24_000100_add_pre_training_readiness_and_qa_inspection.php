<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureTable('center_qa_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['center_id', 'user_id'], 'center_qa_assignments_unique');
        });

        MysqlSafeSchema::ensureColumns('inspections', function (Blueprint $table): void {
            $table->string('inspection_type', 40)->nullable();
            $table->foreignId('qa_verified_by_user_id')->nullable();
            $table->timestamp('qa_verified_at')->nullable();
            $table->foreignId('coordinator_reviewed_by_user_id')->nullable();
            $table->timestamp('coordinator_reviewed_at')->nullable();
            $table->foreignId('finalized_by_user_id')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->boolean('qa_reverification_required')->default(false);
            $table->string('internal_readiness_status', 40)->nullable();
            $table->string('qa_certification_status', 40)->nullable();
        });

        MysqlSafeSchema::ensureColumns('inspection_parameters', function (Blueprint $table): void {
            $table->text('description_mr')->nullable();
            $table->text('description_en')->nullable();
            $table->text('required_standard')->nullable();
            $table->string('measurement_unit', 40)->nullable();
            $table->string('calculation_rule', 60)->nullable();
            $table->string('comparator', 30)->nullable();
            $table->decimal('required_measurement', 12, 2)->nullable();
            $table->text('applicability_criteria')->nullable();
            $table->boolean('mandatory_readiness')->default(false);
            $table->string('master_version', 20)->nullable();
            $table->string('inspection_type', 40)->nullable();
            $table->string('requirement_level', 20)->nullable();
        });

        MysqlSafeSchema::ensureColumns('inspection_answers', function (Blueprint $table): void {
            $table->decimal('required_value', 12, 2)->nullable();
            $table->decimal('actual_value', 12, 2)->nullable();
            $table->decimal('shortfall', 12, 2)->nullable();
            $table->string('measurement_unit', 40)->nullable();
            $table->decimal('fulfillment_percentage', 8, 2)->nullable();
            $table->string('original_status', 30)->nullable();
            $table->json('original_values')->nullable();
        });

        MysqlSafeSchema::ensureColumns('inspection_corrective_actions', function (Blueprint $table): void {
            $table->string('inspection_type', 40)->nullable();
            $table->string('parameter_code', 20)->nullable();
            $table->text('required_standard')->nullable();
            $table->decimal('actual_quantity', 12, 2)->nullable();
            $table->decimal('shortfall', 12, 2)->nullable();
            $table->string('rectification_evidence_path')->nullable();
        });

        MysqlSafeSchema::ensureTable('inspection_correction_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_answer_id')->constrained('inspection_answers')->cascadeOnDelete();
            $table->string('original_status', 30)->nullable();
            $table->json('original_values')->nullable();
            $table->string('corrected_status', 30)->nullable();
            $table->json('corrected_values')->nullable();
            $table->text('correction_reason');
            $table->foreignId('corrected_by_user_id')->constrained('users');
            $table->string('corrected_by_designation', 80)->nullable();
            $table->timestamp('corrected_at');
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_relaxations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('inspection_parameter_id')->nullable()->constrained('inspection_parameters')->nullOnDelete();
            $table->string('parameter_code', 20)->nullable();
            $table->decimal('original_standard', 12, 2)->nullable();
            $table->decimal('relaxed_standard', 12, 2)->nullable();
            $table->string('approval_document')->nullable();
            $table->string('approving_authority')->nullable();
            $table->date('approval_date')->nullable();
            $table->text('approval_reason')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_official_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('scheme_id')->nullable()->constrained('schemes')->nullOnDelete();
            $table->foreignId('center_id')->nullable()->constrained('centers')->nullOnDelete();
            $table->string('approval_type', 60);
            $table->string('status', 40)->default('pending');
            $table->string('reference_number')->nullable();
            $table->string('approving_authority')->nullable();
            $table->date('approval_date')->nullable();
            $table->string('document_path')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('project_readiness_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('scheme_id')->constrained('schemes')->cascadeOnDelete();
            $table->string('parameter_code', 20);
            $table->string('status', 30)->default('not_verified');
            $table->json('values')->nullable();
            $table->text('remarks')->nullable();
            $table->string('evidence_path')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('master_version', 20)->nullable();
            $table->timestamps();
            $table->unique(['scheme_id', 'parameter_code'], 'project_readiness_scheme_param');
        });

        if (Schema::hasTable('inspections')) {
            \Illuminate\Support\Facades\DB::table('inspections')
                ->whereNull('inspection_type')
                ->update(['inspection_type' => 'regular']);
        }
    }

    public function down(): void
    {
        // Non-destructive: historical inspection rows and QA assignments are preserved.
    }
};
