<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            if (! Schema::hasColumn('tasks', 'reference_number')) {
                $table->string('reference_number', 32)->nullable()->unique()->after('id');
            }
            if (! Schema::hasColumn('tasks', 'assigned_at')) {
                $table->timestamp('assigned_at')->nullable()->after('assigned_date');
            }
            if (! Schema::hasColumn('tasks', 'completion_remarks')) {
                $table->text('completion_remarks')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('tasks', 'completed_by_user_id')) {
                $table->foreignId('completed_by_user_id')->nullable()->after('completion_remarks')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('tasks', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('completed_by_user_id');
            }
            if (! Schema::hasColumn('tasks', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('tasks', 'cancellation_reason')) {
                $table->string('cancellation_reason', 500)->nullable()->after('cancelled_by_user_id');
            }
        });

        if (! Schema::hasTable('task_events')) {
            Schema::create('task_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('event_type', 40);
                $table->json('payload')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['task_id', 'created_at']);
            });
        }

        DB::table('tasks')->orderBy('id')->chunkById(200, function ($rows): void {
            foreach ($rows as $row) {
                $updates = [];
                if (empty($row->reference_number)) {
                    $updates['reference_number'] = 'TSK-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT);
                }
                if (empty($row->assigned_at)) {
                    $updates['assigned_at'] = $row->created_at ?: ($row->assigned_date ? $row->assigned_date.' 00:00:00' : now());
                }
                if ($updates !== []) {
                    DB::table('tasks')->where('id', $row->id)->update($updates);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_events');

        Schema::table('tasks', function (Blueprint $table): void {
            foreach (['cancelled_by_user_id', 'completed_by_user_id'] as $column) {
                if (Schema::hasColumn('tasks', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
            foreach (['reference_number', 'assigned_at', 'completion_remarks', 'cancelled_at', 'cancellation_reason'] as $column) {
                if (Schema::hasColumn('tasks', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
