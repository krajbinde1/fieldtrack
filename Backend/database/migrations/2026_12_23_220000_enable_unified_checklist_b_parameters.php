<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inspection_parameters')) {
            return;
        }

        DB::table('inspection_parameters')->update(['enabled' => true]);
    }

    public function down(): void
    {
        // Unified Checklist B keeps all master parameters available for internal inspection.
    }
};
