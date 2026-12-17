<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->date('last_working_date')->nullable()->after('joining_date');
        });

        Schema::create('center_payroll_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->string('structure_method', 32);
            $table->string('calculation_method', 40)->default('actual_calendar_days');
            $table->json('weekly_off_days');
            $table->date('effective_from');
            $table->string('employer_name');
            $table->string('logo_path')->nullable();
            $table->json('statutory_lines')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['center_id', 'effective_from']);
        });

        Schema::create('employee_salary_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->string('structure_method', 32);
            $table->decimal('monthly_gross', 14, 2);
            $table->json('components')->nullable();
            $table->json('statutory_lines')->nullable();
            $table->date('effective_from');
            $table->string('revision_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'effective_from']);
        });

        Schema::create('employee_bank_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('account_holder_name');
            $table->string('bank_name');
            $table->string('account_number');
            $table->string('ifsc_code', 11);
            $table->string('branch_name');
            $table->boolean('is_current')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'is_current']);
        });

        Schema::create('center_holidays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->date('holiday_date');
            $table->boolean('is_paid')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['center_id', 'holiday_date']);
        });

        Schema::create('attendance_correction_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->date('attendance_date');
            $table->string('original_status')->nullable();
            $table->string('original_punch_in', 8)->nullable();
            $table->string('original_punch_out', 8)->nullable();
            $table->string('requested_status');
            $table->string('requested_punch_in', 8)->nullable();
            $table->string('requested_punch_out', 8)->nullable();
            $table->text('reason');
            $table->string('evidence_path')->nullable();
            $table->string('status', 40);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'attendance_date', 'status']);
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 40);
            $table->string('structure_method', 32);
            $table->unsignedTinyInteger('calendar_days');
            $table->json('settings_snapshot');
            $table->json('totals')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->text('early_exception_reason')->nullable();
            $table->text('reopen_reason')->nullable();
            $table->timestamps();
            $table->unique(['center_id', 'year', 'month']);
        });

        Schema::create('payroll_employee_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('employee_code')->nullable();
            $table->string('employee_name');
            $table->string('designation')->nullable();
            $table->json('snapshot');
            $table->decimal('monthly_gross', 14, 2)->default(0);
            $table->decimal('earned_salary', 14, 2)->default(0);
            $table->decimal('attendance_deduction', 14, 2)->default(0);
            $table->decimal('additional_earnings', 14, 2)->default(0);
            $table->decimal('statutory_deduction', 14, 2)->default(0);
            $table->decimal('employer_contribution', 14, 2)->default(0);
            $table->decimal('advance_recovery', 14, 2)->default(0);
            $table->decimal('other_deductions', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->default(0);
            $table->string('payment_status', 24)->default('unpaid');
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->decimal('incentive', 14, 2)->default(0);
            $table->decimal('bonus', 14, 2)->default(0);
            $table->string('adjustment_reason')->nullable();
            $table->string('slip_number')->nullable();
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });

        Schema::create('payroll_payment_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payroll_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->date('payment_date');
            $table->string('payment_mode', 32);
            $table->string('batch_reference');
            $table->string('proof_path')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('salary_advance_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->decimal('requested_amount', 14, 2);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->text('reason');
            $table->string('recovery_method', 24);
            $table->string('approved_recovery_method', 24)->nullable();
            $table->date('recovery_start')->nullable();
            $table->date('approved_recovery_start')->nullable();
            $table->unsignedSmallInteger('installments')->nullable();
            $table->unsignedSmallInteger('approved_installments')->nullable();
            $table->decimal('monthly_recovery', 14, 2)->nullable();
            $table->decimal('approved_monthly_recovery', 14, 2)->nullable();
            $table->decimal('reserved_amount', 14, 2)->default(0);
            $table->string('status', 40);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_path')->nullable();
            $table->decimal('outstanding_at_request', 14, 2)->default(0);
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('final_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->date('resignation_date')->nullable();
            $table->date('last_working_date');
            $table->string('exit_reason');
            $table->decimal('pending_salary', 14, 2)->default(0);
            $table->decimal('incentive', 14, 2)->default(0);
            $table->decimal('bonus', 14, 2)->default(0);
            $table->decimal('leave_encashment', 14, 2)->default(0);
            $table->decimal('gratuity', 14, 2)->default(0);
            $table->decimal('outstanding_advance', 14, 2)->default(0);
            $table->decimal('advance_recovered', 14, 2)->default(0);
            $table->decimal('notice_recovery', 14, 2)->default(0);
            $table->decimal('other_recovery', 14, 2)->default(0);
            $table->decimal('other_dues', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->default(0);
            $table->json('snapshot')->nullable();
            $table->string('status', 40);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        Schema::create('payroll_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->nullable()->constrained('payroll_payment_batches')->nullOnDelete();
            $table->foreignId('payroll_employee_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('salary_advance_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('final_settlement_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->string('kind', 24);
            $table->decimal('amount', 14, 2);
            $table->date('payment_date');
            $table->string('payment_mode', 32);
            $table->string('reference_number')->nullable();
            $table->string('proof_path')->nullable();
            $table->text('remarks')->nullable();
            $table->string('idempotency_key')->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['payroll_employee_line_id', 'kind']);
        });

        Schema::create('salary_advance_ledgers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('center_id')->constrained()->restrictOnDelete();
            $table->foreignId('salary_advance_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('payroll_employee_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('final_settlement_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->decimal('advance_paid', 14, 2)->default(0);
            $table->decimal('recovery_amount', 14, 2)->default(0);
            $table->string('payroll_month', 7)->nullable();
            $table->string('payment_reference')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'created_at']);
        });

        Schema::create('payroll_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 64);
            $table->foreignId('center_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 40)->nullable();
            $table->text('reason')->nullable();
            $table->string('subject_type', 64);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('previous_value')->nullable();
            $table->json('new_value')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
            $table->index(['center_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_audit_logs');
        Schema::dropIfExists('salary_advance_ledgers');
        Schema::dropIfExists('payroll_payments');
        Schema::dropIfExists('final_settlements');
        Schema::dropIfExists('salary_advance_requests');
        Schema::dropIfExists('payroll_payment_batches');
        Schema::dropIfExists('payroll_employee_lines');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('attendance_correction_requests');
        Schema::dropIfExists('center_holidays');
        Schema::dropIfExists('employee_bank_details');
        Schema::dropIfExists('employee_salary_structures');
        Schema::dropIfExists('center_payroll_settings');

        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn('last_working_date');
        });
    }
};
