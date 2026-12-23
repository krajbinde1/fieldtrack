<?php

namespace App\Services\Payroll;

use App\Services\Attendance\AttendanceStatusCalculator;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * Actual-calendar-day salary math in integer paise.
 * A full eligible month with no unpaid time pays the configured monthly salary exactly.
 */
final class PayrollCalculator
{
    public const STATUTORY_NOTE = 'Statutory amounts are used only when an administrator configures them. This payroll does not apply unverified PF, ESIC, Professional Tax, or TDS rates and is not a legal compliance certificate.';

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $year = (int) $input['year'];
        $month = (int) $input['month'];
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $calendarDays = $start->daysInMonth;
        $end = $start->copy()->endOfMonth()->startOfDay();
        $today = Carbon::parse($input['today'])->startOfDay();
        $joining = filled($input['joining_date'] ?? null) ? Carbon::parse($input['joining_date'])->startOfDay() : null;
        $lastWorking = filled($input['last_working_date'] ?? null) ? Carbon::parse($input['last_working_date'])->startOfDay() : null;
        $weekly = array_map('intval', $input['weekly_off_days'] ?? [0]);
        $holidays = $input['holidays'] ?? [];
        $dayMap = $input['days'] ?? [];
        $structures = $input['structures'] ?? [];

        $buckets = [
            'present' => 0, 'half' => 0, 'absent' => 0, 'paid_leave' => 0,
            'unpaid_leave' => 0, 'weekly_off' => 0, 'paid_holiday' => 0, 'future' => 0,
        ];
        $eligible = 0;
        $payableHalf = 0;
        $missingSalary = false;
        $byStructure = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            $employed = ($joining === null || $date->gte($joining)) && ($lastWorking === null || $date->lte($lastWorking));
            if (! $employed) {
                continue;
            }

            $eligible++;
            $structure = $this->structureFor($structures, $date);
            if ($structure === null) {
                $missingSalary = true;
            }

            $day = $dayMap[$key] ?? [];
            $classified = $this->classify($date, $today, $weekly, $holidays, $day);
            $buckets[$classified['bucket']]++;
            $payableHalf += $classified['half'];

            if ($structure !== null && $classified['closed']) {
                $id = (string) $structure['id'];
                $byStructure[$id] ??= ['structure' => $structure, 'payable_half' => 0, 'eligible_half' => 0];
                $byStructure[$id]['payable_half'] += $classified['half'];
                $byStructure[$id]['eligible_half'] += 2;
            } elseif ($structure !== null && ! $classified['closed']) {
                $id = (string) $structure['id'];
                $byStructure[$id] ??= ['structure' => $structure, 'payable_half' => 0, 'eligible_half' => 0];
            }
        }

        $earnedMinor = 0;
        $applicableMinor = 0;
        $grossMinor = 0;
        $segments = [];
        foreach ($byStructure as $row) {
            $gross = Money::minor($row['structure']['monthly_gross']);
            $grossMinor = $gross;
            $segmentEarned = $this->portion($gross, $row['payable_half'], $calendarDays);
            $segmentApplicable = $this->portion($gross, $row['eligible_half'], $calendarDays);
            if ($segmentEarned > $segmentApplicable) {
                $segmentEarned = $segmentApplicable;
            }
            $earnedMinor += $segmentEarned;
            $applicableMinor += $segmentApplicable;
            $segments[] = [
                'effective_from' => $row['structure']['effective_from'],
                'monthly_gross' => Money::fromMinor($gross),
                'earned' => Money::fromMinor($segmentEarned),
                'components' => $row['structure']['components'] ?? [],
            ];
        }

        if ($byStructure === []) {
            $missingSalary = true;
        }

        $deductionMinor = $applicableMinor - $earnedMinor;
        $latest = $this->structureFor($structures, $end) ?? ($structures[0] ?? null);
        $statutory = $this->statutory((array) ($latest['statutory_lines'] ?? []), $payableHalf, $calendarDays);
        $fixedDeductions = $this->fixedDeductionTotal($latest);

        $incentive = Money::minor($input['incentive'] ?? 0);
        $bonus = Money::minor($input['bonus'] ?? 0);
        $additional = Money::minor($input['additional'] ?? 0);
        $otherRequested = Money::minor($input['other_deduction'] ?? 0);
        $advanceAvailable = Money::minor($input['advance_available'] ?? 0);
        $advanceScheduled = Money::minor($input['advance_scheduled'] ?? 0);

        $pot = $earnedMinor + $incentive + $bonus + $additional;
        $fixedApplied = min($fixedDeductions, max(0, $pot));
        $pot -= $fixedApplied;
        $otherApplied = min($otherRequested, max(0, $pot));
        $pot -= $otherApplied;
        $statutoryApplied = min($statutory['employee_minor'], max(0, $pot));
        $pot -= $statutoryApplied;
        $advanceWanted = min($advanceAvailable, $advanceScheduled);
        $advanceApplied = min($advanceWanted, max(0, $pot));
        $pot -= $advanceApplied;

        $payableDays = number_format($payableHalf / 2, 2, '.', '');
        $monthComplete = $today->gt($end);

        return [
            'calendar_days' => $calendarDays,
            'eligible_days' => $eligible,
            'payable_days' => $payableDays,
            'present_days' => $buckets['present'],
            'half_days' => $buckets['half'],
            'absent_days' => $buckets['absent'],
            'paid_leave_days' => $buckets['paid_leave'],
            'unpaid_leave_days' => $buckets['unpaid_leave'],
            'weekly_offs' => $buckets['weekly_off'],
            'paid_holidays' => $buckets['paid_holiday'],
            'future_days' => $buckets['future'],
            'monthly_gross' => Money::fromMinor($grossMinor),
            'applicable_gross' => Money::fromMinor($applicableMinor),
            'earned_salary' => Money::fromMinor($earnedMinor),
            'attendance_deduction' => Money::fromMinor($deductionMinor),
            'incentive' => Money::fromMinor($incentive),
            'bonus' => Money::fromMinor($bonus),
            'additional_earnings' => Money::fromMinor($additional),
            'fixed_deductions' => Money::fromMinor($fixedApplied),
            'fixed_deductions_unapplied' => Money::fromMinor($fixedDeductions - $fixedApplied),
            'other_deductions' => Money::fromMinor($otherApplied),
            'other_deductions_unapplied' => Money::fromMinor($otherRequested - $otherApplied),
            'statutory_deduction' => Money::fromMinor($statutoryApplied),
            'statutory_unapplied' => Money::fromMinor($statutory['employee_minor'] - $statutoryApplied),
            'employer_contribution' => Money::fromMinor($statutory['employer_minor']),
            'statutory_lines' => $statutory['lines'],
            'advance_recovery' => Money::fromMinor($advanceApplied),
            'advance_unapplied' => Money::fromMinor($advanceWanted - $advanceApplied),
            'net_payable' => Money::fromMinor($pot),
            'segments' => $segments,
            'components' => $latest['components'] ?? [],
            'structure_method' => $latest['structure_method'] ?? null,
            'missing_salary' => $missingSalary,
            'month_complete' => $monthComplete,
            'statutory_note' => self::STATUTORY_NOTE,
        ];
    }

    /**
     * @param  list<int>  $weekly
     * @param  array<string, bool>  $holidays
     * @param  array<string, mixed>  $day
     * @return array{bucket: string, half: int, closed: bool}
     */
    private function classify(Carbon $date, Carbon $today, array $weekly, array $holidays, array $day): array
    {
        $closed = $date->lt($today);
        if (in_array($date->dayOfWeek, $weekly, true)) {
            return ['bucket' => 'weekly_off', 'half' => 2, 'closed' => true];
        }

        $key = $date->toDateString();
        if (array_key_exists($key, $holidays) && $holidays[$key] === true) {
            return ['bucket' => 'paid_holiday', 'half' => 2, 'closed' => true];
        }

        $status = $day['correction'] ?? $day['attendance'] ?? null;
        if (! $closed && ! in_array($status, [AttendanceStatusCalculator::STATUS_LEAVE], true) && ($day['leave'] ?? null) === null) {
            return ['bucket' => 'future', 'half' => 0, 'closed' => false];
        }
        if (in_array($status, [AttendanceStatusCalculator::STATUS_PRESENT], true)) {
            return ['bucket' => 'present', 'half' => 2, 'closed' => true];
        }
        if ($status === AttendanceStatusCalculator::STATUS_HALF_DAY) {
            return ['bucket' => 'half', 'half' => 1, 'closed' => true];
        }

        $leave = $day['leave'] ?? null;
        if ($leave === 'paid' || $status === AttendanceStatusCalculator::STATUS_LEAVE) {
            return ['bucket' => 'paid_leave', 'half' => 2, 'closed' => true];
        }
        if ($leave === 'unpaid') {
            return ['bucket' => 'unpaid_leave', 'half' => 0, 'closed' => true];
        }

        if (array_key_exists($key, $holidays) && $holidays[$key] === false) {
            return ['bucket' => 'absent', 'half' => 0, 'closed' => true];
        }

        if (! $closed) {
            return ['bucket' => 'future', 'half' => 0, 'closed' => false];
        }

        return ['bucket' => 'absent', 'half' => 0, 'closed' => true];
    }

    /**
     * @param  list<array<string, mixed>>  $structures
     * @return array<string, mixed>|null
     */
    private function structureFor(array $structures, Carbon $date): ?array
    {
        $chosen = null;
        foreach ($structures as $structure) {
            $from = Carbon::parse($structure['effective_from'])->startOfDay();
            if ($from->lte($date) && ($chosen === null || $from->gt(Carbon::parse($chosen['effective_from'])))) {
                $chosen = $structure;
            }
        }

        return $chosen;
    }

    private function portion(int $grossMinor, int $halfUnits, int $calendarDays): int
    {
        $full = $calendarDays * 2;
        if ($halfUnits >= $full) {
            return $grossMinor;
        }
        if ($halfUnits <= 0 || $grossMinor <= 0) {
            return 0;
        }

        $numerator = $grossMinor * $halfUnits;
        $base = intdiv($numerator, $full);
        if (($numerator % $full) * 2 >= $full) {
            $base++;
        }

        return $base;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{employee_minor: int, employer_minor: int, lines: list<array<string, string>>}
     */
    private function statutory(array $lines, int $payableHalf, int $calendarDays): array
    {
        $employee = 0;
        $employer = 0;
        $shown = [];
        foreach ($lines as $line) {
            $employeePart = $this->portion(Money::minor($line['employee_monthly'] ?? 0), $payableHalf, $calendarDays);
            $employerPart = $this->portion(Money::minor($line['employer_monthly'] ?? 0), $payableHalf, $calendarDays);
            $employee += $employeePart;
            $employer += $employerPart;
            $shown[] = [
                'name' => (string) ($line['name'] ?? 'Statutory'),
                'employee' => Money::fromMinor($employeePart),
                'employer' => Money::fromMinor($employerPart),
            ];
        }

        return ['employee_minor' => $employee, 'employer_minor' => $employer, 'lines' => $shown];
    }

    /**
     * @param  array<string, mixed>|null  $structure
     */
    private function fixedDeductionTotal(?array $structure): int
    {
        if ($structure === null) {
            return 0;
        }

        $rows = $structure['fixed_deductions'] ?? ($structure['components']['fixed_deductions'] ?? []);
        if (! is_array($rows)) {
            return 0;
        }

        $total = 0;
        foreach ($rows as $row) {
            if (is_array($row)) {
                $total += Money::minor($row['amount'] ?? 0);
            }
        }

        return max(0, $total);
    }
}
