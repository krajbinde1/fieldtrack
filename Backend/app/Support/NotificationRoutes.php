<?php

namespace App\Support;

use App\Services\Notifications\ExpenseApprovalAlertService;

final class NotificationRoutes
{
    public const EXPENSES = 'fieldtrack_expenses';

    public const TASKS = 'skillnexus_tasks';

    public const LEAVE = 'skillnexus_leave';

    public const ATTENDANCE = 'skillnexus_attendance';

    public const PAYROLL = 'skillnexus_payroll';

    public const GENERAL = 'skillnexus_general';

    public static function mobile(string $route): string
    {
        $route = trim($route);
        if ($route === '' || ! str_starts_with($route, '/') || str_starts_with($route, '//') || str_starts_with($route, '/admin')) {
            return '';
        }

        return $route;
    }

    public static function channel(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'expense') => self::EXPENSES,
            str_starts_with($type, 'task') => self::TASKS,
            str_starts_with($type, 'leave') => self::LEAVE,
            $type === 'mobilizer_presence', str_starts_with($type, 'attendance'), str_starts_with($type, 'correction') => self::ATTENDANCE,
            str_starts_with($type, 'payroll'), str_starts_with($type, 'salary'), str_starts_with($type, 'advance'), str_starts_with($type, 'settlement'), str_starts_with($type, 'slip') => self::PAYROLL,
            default => self::GENERAL,
        };
    }

    public static function urgent(string $type): bool
    {
        return $type === 'mobilizer_presence'
            || str_starts_with($type, 'attendance_correction')
            || in_array($type, ExpenseApprovalAlertService::ACTIONABLE_TYPES, true);
    }
}
