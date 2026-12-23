<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureColumns('employee_bank_details', function (Blueprint $table): void {
            $table->string('account_type', 32)->nullable()->after('branch_name');
            $table->string('proof_path')->nullable()->after('account_type');
        });
    }

    public function down(): void
    {
        // Keep historical bank rows intact. Columns stay in place.
    }
};
