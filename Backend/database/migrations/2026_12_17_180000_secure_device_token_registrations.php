<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('device_tokens', function (Blueprint $table) {
            $table->string('firebase_project_id', 128)->nullable()->after('installation_id');
            $table->unique('token');
            $table->index(['user_id', 'installation_id']);
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropUnique(['token']);
            $table->dropIndex(['user_id', 'installation_id']);
            $table->dropColumn('firebase_project_id');
        });
    }
};
