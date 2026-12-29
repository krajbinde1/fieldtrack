<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('users', function (Blueprint $table): void {
            $table->string('active_mobile_stable_device_id', 64)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'active_mobile_stable_device_id')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('active_mobile_stable_device_id');
            });
        }
    }
};
