<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('center_manager_assignments')) {
            return;
        }

        if ($this->hasOneManagerIndex()) {
            Schema::table('center_manager_assignments', function (Blueprint $table): void {
                $table->dropUnique('center_manager_assignments_one_manager');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('center_manager_assignments') || $this->hasOneManagerIndex()) {
            return;
        }

        Schema::table('center_manager_assignments', function (Blueprint $table): void {
            $table->unique('center_id', 'center_manager_assignments_one_manager');
        });
    }

    private function hasOneManagerIndex(): bool
    {
        foreach (Schema::getIndexes('center_manager_assignments') as $index) {
            if (($index['name'] ?? '') === 'center_manager_assignments_one_manager') {
                return true;
            }
        }

        return false;
    }
};