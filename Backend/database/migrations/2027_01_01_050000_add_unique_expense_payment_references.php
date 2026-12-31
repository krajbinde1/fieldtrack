<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('expense_payment_reference_sequences')) {
            Schema::create('expense_payment_reference_sequences', function (Blueprint $table) {
                $table->unsignedSmallInteger('year')->primary();
                $table->unsignedInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('expense_payment_reference_reviews')) {
            Schema::create('expense_payment_reference_reviews', function (Blueprint $table) {
                $table->id();
                $table->string('source_table', 40);
                $table->unsignedBigInteger('source_id');
                $table->string('payment_reference', 40)->nullable();
                $table->unsignedSmallInteger('expected_year')->nullable();
                $table->string('reason');
                $table->timestamps();
                $table->unique(['source_table', 'source_id'], 'eprr_source_unique');
            });
        }

        if (Schema::hasTable('expense_payments') && ! Schema::hasColumn('expense_payments', 'payment_reference')) {
            Schema::table('expense_payments', function (Blueprint $table) {
                $table->string('payment_reference', 20)->nullable()->after('id');
            });
        }

        if (Schema::hasTable('expense_claims') && ! Schema::hasColumn('expense_claims', 'payment_reference')) {
            Schema::table('expense_claims', function (Blueprint $table) {
                $table->string('payment_reference', 20)->nullable()->after('claim_number');
            });
        }

        if (! Schema::hasTable('expense_payments') || ! Schema::hasColumn('expense_payments', 'payment_reference')) {
            return;
        }

        $sequences = [];
        $used = [];

        $payments = DB::table('expense_payments')->orderBy('id')->get(['id', 'expense_claim_id', 'payment_reference']);
        foreach ($payments as $payment) {
            $this->rememberExisting($payment->payment_reference, $sequences, $used);
        }
        if (Schema::hasColumn('expense_claims', 'payment_reference')) {
            foreach (DB::table('expense_claims')->whereNotNull('payment_reference')->orderBy('id')->get(['id', 'payment_reference']) as $claim) {
                $this->rememberExisting($claim->payment_reference, $sequences, $used);
            }
        }

        foreach ($payments as $payment) {
            $expenseDate = $this->expenseDate((int) $payment->expense_claim_id);
            $expectedYear = $this->yearFromDate($expenseDate);
            $current = is_string($payment->payment_reference) ? trim($payment->payment_reference) : '';
            if ($current !== '') {
                $this->reviewExisting('expense_payments', (int) $payment->id, $current, $expectedYear);
                continue;
            }
            if ($expectedYear === null) {
                $this->review('expense_payments', (int) $payment->id, null, null, 'Original expense date is missing, so a Payment ID was not assigned.');
                continue;
            }
            $reference = $this->allocate($expectedYear, $sequences, $used);
            DB::table('expense_payments')->where('id', $payment->id)->update(['payment_reference' => $reference]);
        }

        if (Schema::hasColumn('expense_claims', 'payment_reference')) {
            $paidClaimIds = DB::table('expense_payments')->pluck('expense_claim_id')->all();
            $claims = DB::table('expense_claims')
                ->whereIn('payment_status', ['paid', 'settled_via_wallet'])
                ->where('status', 'approved')
                ->orderBy('id')
                ->get(['id', 'payment_reference']);
            foreach ($claims as $claim) {
                if (in_array($claim->id, $paidClaimIds, false)) {
                    continue;
                }
                $expenseDate = $this->expenseDate((int) $claim->id);
                $expectedYear = $this->yearFromDate($expenseDate);
                $current = is_string($claim->payment_reference) ? trim($claim->payment_reference) : '';
                if ($current !== '') {
                    $this->reviewExisting('expense_claims', (int) $claim->id, $current, $expectedYear);
                    continue;
                }
                if ($expectedYear === null) {
                    $this->review('expense_claims', (int) $claim->id, null, null, 'Original expense date is missing, so a Payment ID was not assigned.');
                    continue;
                }
                $reference = $this->allocate($expectedYear, $sequences, $used);
                DB::table('expense_claims')->where('id', $claim->id)->update(['payment_reference' => $reference]);
            }
        }

        foreach ($sequences as $year => $lastNumber) {
            $existing = DB::table('expense_payment_reference_sequences')->where('year', $year)->first();
            if ($existing) {
                DB::table('expense_payment_reference_sequences')->where('year', $year)->update([
                    'last_number' => max((int) $existing->last_number, $lastNumber),
                    'updated_at' => now(),
                ]);
                continue;
            }
            DB::table('expense_payment_reference_sequences')->insert([
                'year' => $year,
                'last_number' => $lastNumber,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->ensureUnique('expense_payments', 'payment_reference', 'ep_payment_reference_unique');
        if (Schema::hasColumn('expense_claims', 'payment_reference')) {
            $this->ensureUnique('expense_claims', 'payment_reference', 'ec_payment_reference_unique');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('expense_payments') && Schema::hasColumn('expense_payments', 'payment_reference')) {
            Schema::table('expense_payments', function (Blueprint $table) {
                $table->dropUnique('ep_payment_reference_unique');
                $table->dropColumn('payment_reference');
            });
        }
        if (Schema::hasTable('expense_claims') && Schema::hasColumn('expense_claims', 'payment_reference')) {
            Schema::table('expense_claims', function (Blueprint $table) {
                $table->dropUnique('ec_payment_reference_unique');
                $table->dropColumn('payment_reference');
            });
        }
        Schema::dropIfExists('expense_payment_reference_reviews');
        Schema::dropIfExists('expense_payment_reference_sequences');
    }

    /**
     * @param  array<int, int>  $sequences
     * @param  array<string, true>  $used
     */
    private function rememberExisting(mixed $value, array &$sequences, array &$used): void
    {
        if (! is_string($value) || preg_match('/^PAY-(\d{4})-(\d{6})$/', $value, $matches) !== 1) {
            return;
        }
        $year = (int) $matches[1];
        $number = (int) $matches[2];
        $sequences[$year] = max($sequences[$year] ?? 0, $number);
        $used[$value] = true;
    }

    private function reviewExisting(string $table, int $id, string $reference, ?int $expectedYear): void
    {
        if (preg_match('/^PAY-(\d{4})-(\d{6})$/', $reference, $matches) !== 1) {
            $this->review($table, $id, $reference, $expectedYear, 'Existing Payment ID does not use the PAY-YYYY-NNNNNN format.');

            return;
        }
        if ($expectedYear !== null && (int) $matches[1] !== $expectedYear) {
            $this->review($table, $id, $reference, $expectedYear, 'Existing Payment ID year does not match the original expense date.');
        }
    }

    private function review(string $table, int $id, ?string $reference, ?int $expectedYear, string $reason): void
    {
        if (! Schema::hasTable('expense_payment_reference_reviews')) {
            return;
        }
        $existing = DB::table('expense_payment_reference_reviews')
            ->where('source_table', $table)
            ->where('source_id', $id)
            ->first();
        $payload = [
            'payment_reference' => $reference,
            'expected_year' => $expectedYear,
            'reason' => $reason,
            'updated_at' => now(),
        ];
        if ($existing) {
            DB::table('expense_payment_reference_reviews')->where('id', $existing->id)->update($payload);

            return;
        }
        DB::table('expense_payment_reference_reviews')->insert($payload + [
            'source_table' => $table,
            'source_id' => $id,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<int, int>  $sequences
     * @param  array<string, true>  $used
     */
    private function allocate(int $year, array &$sequences, array &$used): string
    {
        do {
            $sequences[$year] = ($sequences[$year] ?? 0) + 1;
            $reference = sprintf('PAY-%d-%06d', $year, $sequences[$year]);
        } while (isset($used[$reference]));
        $used[$reference] = true;

        return $reference;
    }

    private function expenseDate(int $claimId): ?string
    {
        if (! Schema::hasTable('expense_items')) {
            return null;
        }
        $date = DB::table('expense_items')
            ->where('expense_claim_id', $claimId)
            ->whereNotNull('expense_date')
            ->orderBy('expense_date')
            ->value('expense_date');

        return is_string($date) && $date !== '' ? substr($date, 0, 10) : null;
    }

    private function yearFromDate(?string $date): ?int
    {
        if (! is_string($date) || preg_match('/^(\d{4})-/', $date, $matches) !== 1) {
            return null;
        }
        $year = (int) $matches[1];

        return $year >= 2000 ? $year : null;
    }

    private function ensureUnique(string $table, string $column, string $name): void
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) === true && array_map('strval', $index['columns'] ?? []) === [$column]) {
                return;
            }
        }
        Schema::table($table, function (Blueprint $blueprint) use ($column, $name) {
            $blueprint->unique($column, $name);
        });
    }
};
