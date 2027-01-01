<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('center_fund_reference_sequences')) {
            Schema::create('center_fund_reference_sequences', function (Blueprint $table) {
                $table->unsignedSmallInteger('year')->primary();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('center_fund_credits') && ! Schema::hasColumn('center_fund_credits', 'fund_reference')) {
            Schema::table('center_fund_credits', function (Blueprint $table) {
                $table->string('fund_reference', 20)->nullable()->after('reference');
            });
        }

        if (! Schema::hasTable('center_fund_credits') || ! Schema::hasColumn('center_fund_credits', 'fund_reference')) {
            return;
        }

        $sequences = [];
        $credits = DB::table('center_fund_credits')
            ->orderBy('credited_on')
            ->orderBy('id')
            ->get(['id', 'credited_on', 'fund_reference']);

        foreach ($credits as $credit) {
            if (is_string($credit->fund_reference) && preg_match('/^FUND-\d{4}-\d{6}$/', $credit->fund_reference) === 1) {
                $year = (int) substr($credit->fund_reference, 5, 4);
                $number = (int) substr($credit->fund_reference, 10, 6);
                $sequences[$year] = max($sequences[$year] ?? 0, $number);
            }
        }

        foreach ($credits as $credit) {
            if (is_string($credit->fund_reference) && $credit->fund_reference !== '') {
                continue;
            }
            $year = (int) substr((string) $credit->credited_on, 0, 4);
            if ($year < 2000) {
                $year = (int) now('Asia/Kolkata')->format('Y');
            }
            $sequences[$year] = ($sequences[$year] ?? 0) + 1;
            DB::table('center_fund_credits')->where('id', $credit->id)->update([
                'fund_reference' => sprintf('FUND-%d-%06d', $year, $sequences[$year]),
            ]);
        }

        foreach ($sequences as $year => $lastNumber) {
            $existing = DB::table('center_fund_reference_sequences')->where('year', $year)->first();
            if ($existing) {
                DB::table('center_fund_reference_sequences')->where('year', $year)->update([
                    'last_number' => max((int) $existing->last_number, $lastNumber),
                    'updated_at' => now(),
                ]);
                continue;
            }
            DB::table('center_fund_reference_sequences')->insert([
                'year' => $year,
                'last_number' => $lastNumber,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE center_fund_credits MODIFY fund_reference VARCHAR(20) NOT NULL');
        }

        $hasUnique = false;
        foreach (Schema::getIndexes('center_fund_credits') as $index) {
            if (($index['unique'] ?? false) === true && array_map('strval', $index['columns'] ?? []) === ['fund_reference']) {
                $hasUnique = true;
                break;
            }
        }
        if (! $hasUnique) {
            Schema::table('center_fund_credits', function (Blueprint $table) {
                $table->unique('fund_reference', 'cfc_fund_reference_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('center_fund_credits') && Schema::hasColumn('center_fund_credits', 'fund_reference')) {
            Schema::table('center_fund_credits', function (Blueprint $table) {
                $table->dropUnique('cfc_fund_reference_unique');
                $table->dropColumn('fund_reference');
            });
        }
        Schema::dropIfExists('center_fund_reference_sequences');
    }
};
