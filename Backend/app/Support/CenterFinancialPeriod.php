<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class CenterFinancialPeriod
{
    /**
     * @return array{period: string, from: ?string, to: ?string, from_date: ?CarbonInterface, to_date: ?CarbonInterface}
     */
    public static function resolve(?string $period, ?string $from, ?string $to): array
    {
        $key = strtolower(trim((string) $period));
        if ($key === '' || $key === 'financial_year' || $key === 'fy') {
            $key = 'financial_year';
        }

        $today = Carbon::today();

        [$fromDate, $toDate] = match ($key) {
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'all_time' => [null, null],
            'custom' => [
                $from ? Carbon::parse($from)->startOfDay() : null,
                $to ? Carbon::parse($to)->endOfDay() : null,
            ],
            default => self::financialYearRange($today),
        };

        if ($key !== 'financial_year' && $key !== 'fy' && $key !== 'custom' && ! in_array($key, ['this_month', 'last_month', 'all_time'], true)) {
            [$fromDate, $toDate] = self::financialYearRange($today);
            $key = 'financial_year';
        }

        return [
            'period' => $key === 'fy' ? 'financial_year' : $key,
            'from' => $fromDate?->toDateString(),
            'to' => $toDate?->toDateString(),
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ];
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    public static function financialYearRange(CarbonInterface $reference): array
    {
        $year = $reference->month >= 4 ? $reference->year : $reference->year - 1;
        $start = Carbon::create($year, 4, 1)->startOfDay();
        $end = Carbon::create($year + 1, 3, 31)->endOfDay();

        return [$start, $end];
    }
}