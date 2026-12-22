<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_head_scheme_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('scheme_id')->constrained('schemes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'scheme_id']);
        });

        if (! Schema::hasTable('project_head_assignments')) {
            return;
        }

        $now = now();
        foreach (DB::table('project_head_assignments')->get() as $row) {
            $project = DB::table('projects')->where('id', $row->project_id)->first();
            if ($project === null) {
                continue;
            }
            $schemeId = DB::table('schemes')
                ->when(filled($project->code), fn ($q) => $q->where('code', $project->code))
                ->when(filled($project->name), fn ($q) => $q->orWhere('name', $project->name))
                ->value('id');
            if ($schemeId === null) {
                continue;
            }
            DB::table('project_head_scheme_assignments')->updateOrInsert(
                ['user_id' => $row->user_id, 'scheme_id' => $schemeId],
                ['created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_head_scheme_assignments');
    }
};