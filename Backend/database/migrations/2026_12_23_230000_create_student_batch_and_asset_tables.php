<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('admissions', function (Blueprint $table): void {
            $table->date('date_of_birth')->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('parent_name')->nullable();
            $table->string('parent_mobile', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('education', 120)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('admission_number', 60)->nullable();
            $table->string('trade_name')->nullable();
            $table->string('student_status', 40)->nullable();
            $table->boolean('is_residential')->nullable();
        });

        MysqlSafeSchema::ensureColumns('inspection_batches', function (Blueprint $table): void {
            $table->unsignedInteger('approved_capacity')->nullable();
            $table->unsignedInteger('training_hours')->nullable();
            $table->string('residential_mix', 40)->nullable();
            $table->string('scheme_version', 40)->nullable();
            $table->date('ojt_start_date')->nullable();
            $table->date('ojt_end_date')->nullable();
            $table->date('assessment_scheduled_on')->nullable();
            $table->string('lifecycle_status', 40)->nullable();
        });

        MysqlSafeSchema::ensureColumns('inspection_batch_candidates', function (Blueprint $table): void {
            $table->string('enrollment_status', 40)->nullable();
            $table->string('status_reason', 500)->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('exited_at')->nullable();
        });

        MysqlSafeSchema::ensureTable('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->unique()->constrained('admissions')->cascadeOnDelete();
            $table->string('student_status', 40)->default('active');
            $table->string('hostel_name')->nullable();
            $table->string('room_number', 40)->nullable();
            $table->string('bed_reference', 40)->nullable();
            $table->date('hostel_admitted_on')->nullable();
            $table->date('hostel_left_on')->nullable();
            $table->string('accommodation_status', 40)->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('inspection_batch_trainers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['inspection_batch_id', 'employee_id'], 'insp_batch_trainer_unique');
        });

        MysqlSafeSchema::ensureTable('student_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->date('attendance_date');
            $table->string('status', 20);
            $table->string('source', 20)->default('internal');
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['admission_id', 'inspection_batch_id', 'attendance_date'], 'stu_att_unique');
        });

        MysqlSafeSchema::ensureTable('student_attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_attendance_id')->constrained('student_attendances')->cascadeOnDelete();
            $table->string('from_status', 20);
            $table->string('to_status', 20);
            $table->foreignId('corrected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_entitlement_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->boolean('requires_acknowledgement')->default(false);
            $table->boolean('links_asset_allocation')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_entitlement_requirements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('scheme_id')->nullable()->constrained('schemes')->nullOnDelete();
            $table->unsignedBigInteger('student_entitlement_type_id');
            $table->foreign('student_entitlement_type_id', 'stu_ent_req_type_fk')->references('id')->on('student_entitlement_types')->cascadeOnDelete();
            $table->unsignedInteger('required_quantity')->nullable();
            $table->date('due_on')->nullable();
            $table->string('source_reference')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_entitlement_distributions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->unsignedBigInteger('student_entitlement_type_id');
            $table->foreign('student_entitlement_type_id', 'stu_ent_dist_type_fk')->references('id')->on('student_entitlement_types')->restrictOnDelete();
            $table->unsignedInteger('required_quantity')->nullable();
            $table->unsignedInteger('distributed_quantity');
            $table->date('distributed_on');
            $table->foreignId('distributed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('asset_allocation_id')->nullable();
            $table->string('evidence_path')->nullable();
            $table->boolean('acknowledged')->default(false);
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_ojt_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->boolean('ojt_applicable')->default(true);
            $table->string('company_name')->nullable();
            $table->string('location')->nullable();
            $table->string('supervisor_name')->nullable();
            $table->date('planned_start_on')->nullable();
            $table->date('actual_joining_on')->nullable();
            $table->date('planned_completion_on')->nullable();
            $table->date('actual_completion_on')->nullable();
            $table->unsignedInteger('duration_hours')->nullable();
            $table->string('stipend_note')->nullable();
            $table->string('status', 40)->default('not_yet_due');
            $table->string('joining_evidence_path')->nullable();
            $table->string('completion_certificate_path')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_assessments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->string('assessment_type', 80)->nullable();
            $table->string('assessment_agency')->nullable();
            $table->date('scheduled_on')->nullable();
            $table->date('actual_on')->nullable();
            $table->decimal('marks', 8, 2)->nullable();
            $table->string('result', 40)->nullable();
            $table->string('status', 40)->default('not_yet_due');
            $table->string('document_path')->nullable();
            $table->unsignedInteger('attempt_number')->default(1);
            $table->foreignId('previous_assessment_id')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_certifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('student_assessment_id')->nullable()->constrained('student_assessments')->nullOnDelete();
            $table->string('certification_agency')->nullable();
            $table->string('certificate_number', 80)->nullable();
            $table->date('issued_on')->nullable();
            $table->string('certificate_path')->nullable();
            $table->string('verification_status', 40)->default('pending');
            $table->date('distributed_on')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_placements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('inspection_batch_id')->constrained('inspection_batches')->cascadeOnDelete();
            $table->string('company_name')->nullable();
            $table->string('job_designation')->nullable();
            $table->string('job_location')->nullable();
            $table->date('joining_on')->nullable();
            $table->decimal('monthly_salary', 12, 2)->nullable();
            $table->string('employment_type', 40)->nullable();
            $table->string('offer_letter_path')->nullable();
            $table->string('joining_proof_path')->nullable();
            $table->string('salary_proof_path')->nullable();
            $table->string('verification_status', 40)->default('pending');
            $table->string('status', 40)->default('placement_pending');
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_retention_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_placement_id')->constrained('student_placements')->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->date('tracked_on');
            $table->string('employment_status', 40);
            $table->string('confirmation_source', 40)->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('evidence_path')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->date('next_tracking_due_on')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->json('context')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('student_document_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('admission_id')->constrained('admissions')->cascadeOnDelete();
            $table->foreignId('admission_document_id')->nullable()->constrained('admission_documents')->nullOnDelete();
            $table->string('document_type', 64);
            $table->string('status', 40)->default('pending');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['admission_id', 'document_type'], 'stu_doc_ver_unique');
        });

        MysqlSafeSchema::ensureTable('asset_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_category_id')->constrained('asset_categories')->cascadeOnDelete();
            $table->string('name');
            $table->string('tracking_mode', 20)->default('individual');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['asset_category_id', 'name'], 'asset_type_cat_name_unique');
        });

        MysqlSafeSchema::ensureTable('asset_numbering_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('prefix', 20)->default('NND');
            $table->unsignedInteger('next_sequence')->default(1);
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('asset_category_id')->constrained('asset_categories')->restrictOnDelete();
            $table->foreignId('asset_type_id')->nullable()->constrained('asset_types')->nullOnDelete();
            $table->string('tracking_mode', 20);
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number', 80)->nullable();
            $table->string('unique_asset_id', 60)->unique();
            $table->string('qr_token', 80)->unique();
            $table->date('registered_on')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('available_quantity')->default(1);
            $table->string('location')->nullable();
            $table->date('purchased_on')->nullable();
            $table->decimal('purchase_amount', 12, 2)->nullable();
            $table->string('supplier')->nullable();
            $table->date('warranty_expires_on')->nullable();
            $table->string('condition', 20)->default('working');
            $table->string('allocation_status', 20)->default('available');
            $table->string('transfer_status', 30)->default('none');
            $table->string('lifecycle', 20)->default('active');
            $table->string('invoice_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
            $table->unique(['center_id', 'serial_number'], 'asset_center_serial_unique');
        });

        MysqlSafeSchema::ensureTable('asset_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->string('assignee_type', 20);
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('inspection_batch_id')->nullable()->constrained('inspection_batches')->nullOnDelete();
            $table->date('allocated_on');
            $table->string('condition_at_issue', 20)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->date('expected_return_on')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('condition_at_return', 20)->nullable();
            $table->string('status', 20)->default('allocated');
            $table->string('evidence_path')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->foreignId('allocated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('source_center_id')->constrained('centers')->cascadeOnDelete();
            $table->foreignId('destination_center_id')->constrained('centers')->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('reason', 500);
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->string('dispatch_evidence_path')->nullable();
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->string('condition_at_dispatch', 20)->nullable();
            $table->string('condition_at_receipt', 20)->nullable();
            $table->string('status', 30)->default('requested');
            $table->string('remarks', 500)->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_repairs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->date('breakdown_on');
            $table->string('problem', 1000);
            $table->string('photo_path')->nullable();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vendor')->nullable();
            $table->decimal('estimated_cost', 12, 2)->nullable();
            $table->decimal('actual_cost', 12, 2)->nullable();
            $table->date('repair_started_on')->nullable();
            $table->date('expected_completion_on')->nullable();
            $table->date('actual_completion_on')->nullable();
            $table->string('invoice_path')->nullable();
            $table->string('warranty_claim_status', 40)->nullable();
            $table->string('status', 40)->default('reported');
            $table->string('final_condition', 20)->nullable();
            $table->foreignId('expense_claim_id')->nullable()->constrained('expense_claims')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_stock_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->unsignedInteger('registered_quantity');
            $table->unsignedInteger('physical_quantity');
            $table->unsignedInteger('working_quantity');
            $table->unsignedInteger('non_working_quantity');
            $table->unsignedInteger('under_repair_quantity');
            $table->unsignedInteger('allocated_quantity');
            $table->integer('missing_quantity');
            $table->integer('variance');
            $table->date('verified_on');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->string('evidence_path')->nullable();
            $table->string('discrepancy_status', 40)->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('center_id')->nullable()->constrained('centers')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->json('context')->nullable();
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('asset_disposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('requested');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Additive migration. Existing admission, batch and inspection records are preserved.
    }
};
