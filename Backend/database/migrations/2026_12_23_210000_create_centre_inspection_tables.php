<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('schemes', function (Blueprint $table): void {
            $table->string('pia_legal_name')->nullable();
            $table->string('prn', 80)->nullable();
            $table->string('sanction_number', 80)->nullable();
            $table->string('scheme_version', 40)->nullable();
            $table->date('commenced_on')->nullable();
            $table->string('project_type', 40)->nullable();
        });

        MysqlSafeSchema::ensureColumns('centers', function (Blueprint $table): void {
            $table->string('centre_stage', 60)->nullable();
            $table->string('residential_type', 40)->nullable();
            $table->unsignedInteger('approved_capacity')->nullable();
        });

        MysqlSafeSchema::ensureTable('inspection_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('full_name');
            $table->string('scoring_mode', 40);
            $table->boolean('master_data_ready')->default(false);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_template_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_template_id')->constrained('inspection_templates')->cascadeOnDelete();
            $table->string('version', 20);
            $table->string('status', 30)->default('active');
            $table->timestamp('effective_from')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();
            $table->unique(['inspection_template_id', 'version'], 'insp_tpl_ver_unique');
        });

        MysqlSafeSchema::ensureTable('inspection_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_template_version_id')->constrained('inspection_template_versions')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name_mr');
            $table->string('name_en');
            $table->string('source_clause')->nullable();
            $table->string('default_scope', 30)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['inspection_template_version_id', 'code'], 'insp_sec_ver_code');
        });

        MysqlSafeSchema::ensureTable('inspection_parameters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_template_version_id')->constrained('inspection_template_versions')->cascadeOnDelete();
            $table->foreignId('inspection_section_id')->constrained('inspection_sections')->cascadeOnDelete();
            $table->string('code', 20);
            $table->text('question_mr');
            $table->text('question_en');
            $table->string('scope', 30);
            $table->string('applicability_rule', 40);
            $table->string('answer_type', 30);
            $table->string('evidence_requirement', 30)->nullable();
            $table->unsignedInteger('required_quantity')->nullable();
            $table->string('due_date_rule', 40)->nullable();
            $table->string('source_status', 60);
            $table->string('source_document')->nullable();
            $table->string('source_clause')->nullable();
            $table->string('notification_number', 80)->nullable();
            $table->date('notification_date')->nullable();
            $table->string('source_page', 40)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->date('effective_date')->nullable();
            $table->string('verification_status', 40)->nullable();
            $table->string('approved_relaxation')->nullable();
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['inspection_template_version_id', 'code'], 'insp_param_ver_code');
        });

        MysqlSafeSchema::ensureTable('inspection_document_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name_mr');
            $table->string('name_en');
            $table->string('label_mr');
            $table->string('label_en');
            $table->string('sf_reference', 40);
            $table->string('source_status', 60);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('scheme_id')->constrained('schemes')->cascadeOnDelete();
            $table->string('name');
            $table->string('batch_number', 60)->nullable();
            $table->string('trade_name');
            $table->string('qp_code', 60)->nullable();
            $table->date('start_date')->nullable();
            $table->date('scheduled_completion_date')->nullable();
            $table->string('batch_stage', 80)->default('admission_enrollment');
            $table->boolean('has_ojt')->nullable();
            $table->boolean('requires_assessment')->nullable();
            $table->date('assessment_due_on')->nullable();
            $table->date('placement_due_on')->nullable();
            $table->date('post_placement_due_on')->nullable();
            $table->unsignedInteger('candidate_strength')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_batch_candidates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->boolean('is_residential')->nullable();
            $table->string('progress_stage', 80)->nullable();
            $table->timestamps();
            $table->unique(['inspection_batch_id', 'admission_id'], 'insp_batch_adm_unique');
        });

        MysqlSafeSchema::ensureTable('centre_stage_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->string('from_stage', 60)->nullable();
            $table->string('to_stage', 60);
            $table->timestamp('changed_at');
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('batch_stage_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->string('from_stage', 80)->nullable();
            $table->string('to_stage', 80);
            $table->timestamp('changed_at');
            $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->boolean('skipped')->default(false);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspections', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number', 40)->nullable()->unique();
            $table->string('checklist_code', 10);
            $table->foreignId('inspection_template_version_id')->constrained('inspection_template_versions');
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('scheme_id')->nullable()->constrained('schemes')->nullOnDelete();
            $table->foreignId('inspector_user_id')->constrained('users');
            $table->string('inspector_designation')->nullable();
            $table->string('scope', 40);
            $table->string('status', 40)->default('draft');
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->json('basic_details')->nullable();
            $table->json('selected_batch_ids')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('previous_inspection_id')->nullable()->constrained('inspections')->nullOnDelete();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_parameter_id')->constrained('inspection_parameters');
            $table->string('unit_key', 80);
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('status', 30)->default('not_verified');
            $table->string('auto_status', 30)->nullable();
            $table->boolean('override_requested')->default(false);
            $table->string('override_reason', 500)->nullable();
            $table->string('override_status', 30)->nullable();
            $table->json('values')->nullable();
            $table->text('remarks_mr')->nullable();
            $table->text('observation_mr')->nullable();
            $table->text('corrective_action_mr')->nullable();
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('corrective_due_date')->nullable();
            $table->timestamps();
            $table->unique(['inspection_id', 'inspection_parameter_id', 'unit_key'], 'insp_ans_unit_unique');
        });

        MysqlSafeSchema::ensureTable('inspection_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_answer_id')->nullable()->constrained('inspection_answers')->nullOnDelete();
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime_type', 80)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->string('kind', 30)->default('photo');
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_document_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->unsignedBigInteger('inspection_document_type_id');
            $table->foreign('inspection_document_type_id', 'insp_doc_ver_type_fk')->references('id')->on('inspection_document_types');
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('status', 30)->default('not_verified');
            $table->string('reference_number', 80)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('remarks_mr')->nullable();
            $table->string('reuse_path')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_score_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->string('score_scope', 40);
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->string('stage_code', 80)->nullable();
            $table->unsignedInteger('applicable_count')->default(0);
            $table->unsignedInteger('compliant_count')->default(0);
            $table->unsignedInteger('non_compliant_count')->default(0);
            $table->unsignedInteger('not_applicable_count')->default(0);
            $table->unsignedInteger('not_yet_due_count')->default(0);
            $table->unsignedInteger('not_verified_count')->default(0);
            $table->unsignedInteger('inactive_count')->default(0);
            $table->decimal('compliance_percentage', 6, 2)->nullable();
            $table->boolean('scorable')->default(false);
            $table->json('calculation')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_corrective_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_answer_id')->constrained('inspection_answers')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->string('status', 40)->default('open');
            $table->text('observation_mr');
            $table->text('corrective_action_mr');
            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rectification_remarks_mr')->nullable();
            $table->string('source_reference')->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_reverification_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('original_inspection_id');
            $table->foreign('original_inspection_id', 'insp_reverify_orig_fk')->references('id')->on('inspections')->cascadeOnDelete();
            $table->unsignedBigInteger('reverification_inspection_id');
            $table->foreign('reverification_inspection_id', 'insp_reverify_insp_fk')->references('id')->on('inspections')->cascadeOnDelete();
            $table->unsignedBigInteger('inspection_corrective_action_id')->nullable();
            $table->foreign('inspection_corrective_action_id', 'insp_reverify_action_fk')->references('id')->on('inspection_corrective_actions')->nullOnDelete();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('result', 40);
            $table->text('remarks_mr')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->nullable()->constrained('inspections')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->json('context')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_applicability_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('inspection_answer_id')->constrained('inspection_answers')->cascadeOnDelete();
            $table->string('requested_status', 30);
            $table->string('reason', 500);
            $table->string('evidence_path')->nullable();
            $table->string('approval_status', 30)->default('pending');
            $table->foreignId('requested_by_user_id')->constrained('users');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Non-destructive: inspection history is retained.
    }
};
