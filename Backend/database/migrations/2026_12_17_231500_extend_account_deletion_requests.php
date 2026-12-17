<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('account_deletion_requests', function (Blueprint $table) {
            $table->string('submitted_contact')->nullable()->after('login_id');
            $table->timestamp('identity_verified_at')->nullable()->after('status');
            $table->text('decision_reason')->nullable()->after('identity_verified_at');
            $table->unsignedBigInteger('decided_by')->nullable()->after('decision_reason');
            $table->index('decided_by', 'adr_decided_by_idx');
            $table->timestamp('decided_at')->nullable()->after('decided_by');
            $table->timestamp('deactivated_at')->nullable()->after('decided_at');
        });

        MysqlSafeSchema::ensureTable('account_deletion_request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_deletion_request_id')->constrained(indexName: 'adr_events_request_fk')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained(table: 'users', indexName: 'adr_events_actor_fk')->nullOnDelete();
            $table->string('action');
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_request_events');

        Schema::table('account_deletion_requests', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_contact',
                'identity_verified_at',
                'decision_reason',
                'decided_by',
                'decided_at',
                'deactivated_at',
            ]);
        });
    }
};
