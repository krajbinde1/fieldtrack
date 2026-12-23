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
        MysqlSafeSchema::ensureColumns('users', function (Blueprint $table): void {
            $table->boolean('device_registration_enabled')->default(true);
        });

        if (Schema::hasColumn('users', 'device_registration_enabled') && Schema::hasColumn('users', 'is_play_review')) {
            DB::table('users')
                ->where('is_play_review', true)
                ->update(['device_registration_enabled' => false]);
        }

        MysqlSafeSchema::ensureTable('user_device_policy_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('previous_enabled');
            $table->boolean('new_enabled');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->timestamps();
        });

        MysqlSafeSchema::ensureTable('user_password_reset_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reset_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reset_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_password_reset_audits');
        Schema::dropIfExists('user_device_policy_audits');

        if (Schema::hasColumn('users', 'device_registration_enabled')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('device_registration_enabled');
            });
        }
    }
};
