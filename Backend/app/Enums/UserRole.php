<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Director = 'director';
    case CenterCoordinator = 'center_coordinator';
    case ProjectHead = 'project_head';
    case CenterManager = 'center_manager';
    case QaTeam = 'qa_team';
    case FinanceTeam = 'finance_team';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Director => 'Director',
            self::CenterCoordinator => 'Center Coordinator',
            self::ProjectHead => 'Project Manager',
            self::CenterManager => 'Center Manager',
            self::QaTeam => 'QA Team',
            self::FinanceTeam => 'Finance Team',
            self::Employee => 'Employee',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            if ($case === self::ProjectHead) {
                continue;
            }

            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function mobileValues(): array
    {
        return array_values(array_map(
            static fn (self $role): string => $role->value,
            self::cases(),
        ));
    }

    /**
     * Mobile login roles listed in Device Management.
     * Derived from mobileValues() so a newly introduced mobile role is included automatically.
     * Admin is excluded because Admin web login is not device-locked.
     *
     * @return list<string>
     */
    public static function deviceManagementValues(): array
    {
        return array_values(array_filter(
            self::mobileValues(),
            static fn (string $role): bool => $role !== self::Admin->value,
        ));
    }

    /**
     * @return array<string, string>
     */
    public static function deviceManagementOptions(): array
    {
        $options = [];

        foreach (self::deviceManagementValues() as $value) {
            $options[$value] = self::tryFromMixed($value)->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function webValues(): array
    {
        return [
            self::Admin->value,
            self::Director->value,
            self::ProjectHead->value,
            self::CenterCoordinator->value,
            self::CenterManager->value,
            self::QaTeam->value,
            self::FinanceTeam->value,
        ];
    }

    public static function tryFromMixed(?string $value): self
    {
        if ($value === null || $value === '') {
            return self::Employee;
        }

        return self::tryFrom($value) ?? self::Employee;
    }

    public function canPunch(): bool
    {
        return $this === self::Employee || $this === self::CenterManager;
    }

    public function canAccessWeb(): bool
    {
        return in_array($this, [
            self::Admin,
            self::Director,
            self::ProjectHead,
            self::CenterCoordinator,
            self::CenterManager,
            self::QaTeam,
            self::FinanceTeam,
        ], true);
    }

    public function canViewAllOrganization(): bool
    {
        return $this === self::Admin;
    }

    /**
     * @return list<string>
     */
    public function mobilePermissions(): array
    {
        return match ($this) {
            self::CenterCoordinator => [
                'coordinator_dashboard',
                'attendance_view_assigned',
                'route_tracking_view_assigned',
                'leave_view_assigned',
                'expense_approve_assigned',
                'admissions_view_assigned',
                'admission_target_view_assigned',
            ],
            self::Employee => [
                'attendance',
                'route_tracking',
                'admissions',
                'leaves',
                'expenses',
                'admission_targets',
            ],
            self::CenterManager => [
                'center_manager_dashboard',
                'attendance_view_center',
                'route_tracking_view_center',
                'leave_manage_center',
                'expense_manage_center',
                'admission_review_center',
                'admission_target_manage_center',
            ],
            self::QaTeam => [
                'qa_team_dashboard',
                'inspection_perform_assigned',
                'inspection_qa_verify_assigned',
            ],
            self::ProjectHead => [
                'project_manager_dashboard',
                'attendance_view_assigned',
                'route_tracking_view_assigned',
                'leave_view_assigned',
                'admissions_view_assigned',
                'admission_target_view_assigned',
                'expense_view_assigned',
                'wallet_view_assigned',
                'financial_report_view_assigned',
            ],
            self::FinanceTeam => [
                'finance_dashboard',
                'expense_payment',
                'wallet_view_assigned',
            ],
            self::Director => [
                'director_dashboard',
                'attendance_view_assigned',
                'route_tracking_view_assigned',
                'leave_view_assigned',
                'expense_approve_assigned',
                'expense_payment',
                'admissions_view_assigned',
                'admission_target_view_assigned',
            ],
            self::Admin => [
                'admin_dashboard',
                'attendance_view_all',
                'route_tracking_view_all',
                'leave_view_all',
                'expense_approve_all',
                'expense_payment',
                'admissions_view_all',
                'admission_target_view_all',
            ],
        };
    }
}
