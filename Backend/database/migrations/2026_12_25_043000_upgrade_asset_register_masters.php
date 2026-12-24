<?php

use App\Database\MysqlSafeSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        MysqlSafeSchema::ensureTable('asset_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('center_id')->constrained('centers')->cascadeOnDelete();
            $table->string('location_type', 40);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['center_id', 'name'], 'asset_loc_center_name_unique');
        });

        MysqlSafeSchema::ensureTable('asset_expense_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('expense_claim_id')->constrained('expense_claims')->restrictOnDelete();
            $table->foreignId('expense_item_id')->nullable()->constrained('expense_items')->nullOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('allocated_amount', 12, 2)->default(0);
            $table->timestamps();
            $table->index(['expense_claim_id', 'expense_item_id'], 'asset_exp_claim_item_idx');
        });

        MysqlSafeSchema::ensureColumns('assets', function (Blueprint $table): void {
            $table->foreignId('asset_location_id')->nullable()->constrained('asset_locations')->nullOnDelete();
            $table->unsignedInteger('working_quantity')->default(0);
            $table->unsignedInteger('non_working_quantity')->default(0);
            $table->unsignedInteger('under_repair_quantity')->default(0);
            $table->string('invoice_reference', 120)->nullable();
            $table->string('sop_form', 20)->nullable();
            $table->unsignedInteger('required_quantity')->nullable();
            $table->string('asset_source', 20)->default('manual');
        });

        if (Schema::hasTable('assets') && Schema::hasColumn('assets', 'working_quantity')) {
            DB::table('assets')->where('working_quantity', 0)->where('non_working_quantity', 0)->where('under_repair_quantity', 0)->orderBy('id')->each(function (object $asset): void {
                $quantity = max(1, (int) $asset->quantity);
                DB::table('assets')->where('id', $asset->id)->update([
                    'working_quantity' => $asset->condition === 'working' ? $quantity : 0,
                    'non_working_quantity' => $asset->condition === 'non_working' ? $quantity : 0,
                    'under_repair_quantity' => $asset->condition === 'under_repair' ? $quantity : 0,
                ]);
            });
        }
    }

    public function down(): void
    {
        // Historical asset rows stay in place. New columns and tables are retained.
    }
};
