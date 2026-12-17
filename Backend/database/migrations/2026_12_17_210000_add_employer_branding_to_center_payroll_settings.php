<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('center_payroll_settings', function (Blueprint $table): void {
            $table->text('employer_address')->nullable()->after('employer_name');
            $table->string('employer_contact')->nullable()->after('employer_address');
            $table->text('employer_registration')->nullable()->after('employer_contact');
        });
    }

    public function down(): void
    {
        Schema::table('center_payroll_settings', function (Blueprint $table): void {
            $table->dropColumn(['employer_address', 'employer_contact', 'employer_registration']);
        });
    }
};
