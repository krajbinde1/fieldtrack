<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('expense_items', 'expense_classification')) {
                $table->string('expense_classification', 32)->nullable()->after('type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('expense_items', function (Blueprint $table): void {
            if (Schema::hasColumn('expense_items', 'expense_classification')) {
                $table->dropColumn('expense_classification');
            }
        });
    }
};