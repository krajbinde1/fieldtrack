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

        if ($this->hasIndex('center_manager_assignments_one_manager')) {
            Schema::table('center_manager_assignments', function (Blueprint $table): void {
                $table->dropUnique('center_manager_assignments_one_manager');
            });
        }

        if (! $this->hasIndex('center_manager_assignments_center_id_user_id_unique')) {
            Schema::table('center_manager_assignments', function (Blueprint $table): void {
                $table->unique(['center_id', 'user_id'], 'center_manager_assignments_center_id_user_id_unique');
            });
        }
    }

    public function down(): void
    {
        // Existing manager assignments are preserved. The one-manager limit is not restored.
    }

    private function hasIndex(string $name): bool
    {
        foreach (Schema::getIndexes('center_manager_assignments') as $index) {
            if (($index['name'] ?? '') === $name) {
                return true;
            }
        }

        return false;
    }
};
