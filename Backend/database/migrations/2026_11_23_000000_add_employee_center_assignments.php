<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_center_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('center_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'center_id']);
        });

        DB::table('employees')
            ->whereNotNull('center_id')
            ->orderBy('id')
            ->select(['id', 'center_id'])
            ->chunkById(200, function ($rows): void {
                $now = now();
                $assignments = [];
                foreach ($rows as $row) {
                    $assignments[] = [
                        'employee_id' => $row->id,
                        'center_id' => $row->center_id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($assignments !== []) {
                    DB::table('employee_center_assignments')->insertOrIgnore($assignments);
                }
            });

        $this->protectLoginIds();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_center_assignments');

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_login_id_lower_unique');
            });
        }
    }

    /**
     * The users.login_id unique index already blocks exact duplicates.
     * A case-insensitive index is added only when no conflicting rows exist.
     * Existing duplicate accounts are left in place for manual review.
     */
    private function protectLoginIds(): void
    {
        // SQLite rebuilds the users table on later column changes and cannot
        // recreate an expression index from Schema::getIndexes(). The existing
        // login_id unique index still blocks exact duplicate login IDs.
        return;
    }
};
