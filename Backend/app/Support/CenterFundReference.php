<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class CenterFundReference
{
    public static function enabled(): bool
    {
        return Schema::hasTable('center_fund_credits')
            && Schema::hasColumn('center_fund_credits', 'fund_reference')
            && Schema::hasTable('center_fund_reference_sequences');
    }

    public static function display(?string $fundReference, ?string $fallback = null): string
    {
        $value = trim((string) $fundReference);
        if ($value !== '') {
            return $value;
        }

        return trim((string) $fallback);
    }

    public static function next(string $creditDate): string
    {
        if (! self::enabled()) {
            throw new RuntimeException('Fund references are not available until the fund reference migration is applied.');
        }

        $year = (int) substr($creditDate, 0, 4);
        if ($year < 2000) {
            $year = (int) now('Asia/Kolkata')->format('Y');
        }

        return DB::transaction(function () use ($year): string {
            $row = DB::table('center_fund_reference_sequences')->where('year', $year)->lockForUpdate()->first();
            if ($row === null) {
                try {
                    DB::table('center_fund_reference_sequences')->insert([
                        'year' => $year,
                        'last_number' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable) {
                    // Another request created the year row first.
                }
                $row = DB::table('center_fund_reference_sequences')->where('year', $year)->lockForUpdate()->first();
            }
            if ($row === null) {
                throw new RuntimeException('Unable to allocate a fund reference.');
            }
            $next = ((int) $row->last_number) + 1;
            DB::table('center_fund_reference_sequences')->where('year', $year)->update([
                'last_number' => $next,
                'updated_at' => now(),
            ]);

            return sprintf('FUND-%d-%06d', $year, $next);
        });
    }
};
