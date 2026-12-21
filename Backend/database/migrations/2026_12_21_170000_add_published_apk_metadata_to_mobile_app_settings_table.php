<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mobile_app_settings')) {
            return;
        }

        Schema::table('mobile_app_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('mobile_app_settings', 'published_apk_sha256')) {
                $table->string('published_apk_sha256', 64)->nullable()->after('apk_url');
            }
            if (! Schema::hasColumn('mobile_app_settings', 'published_apk_size')) {
                $table->unsignedBigInteger('published_apk_size')->nullable()->after('published_apk_sha256');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('mobile_app_settings')) {
            return;
        }

        Schema::table('mobile_app_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('mobile_app_settings', 'published_apk_size')) {
                $table->dropColumn('published_apk_size');
            }
            if (Schema::hasColumn('mobile_app_settings', 'published_apk_sha256')) {
                $table->dropColumn('published_apk_sha256');
            }
        });
    }
};