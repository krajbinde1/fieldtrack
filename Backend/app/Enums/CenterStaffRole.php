<?php

namespace App\Enums;

enum CenterStaffRole: string
{
    case Trainer = 'trainer';
    case Mobilizer = 'mobilizer';
    case FoodHostelSupervisor = 'food_hostel_supervisor';
    case Housekeeper = 'housekeeper';
    case QTeam = 'q_team';
    case Counsellor = 'counsellor';
    case Receptionist = 'receptionist';
    case Mis = 'mis';
    case PlacementOfficer = 'placement_officer';
    case Warden = 'warden';
    case Watchman = 'watchman';

    public function label(): string
    {
        return match ($this) {
            self::Trainer => 'Trainer',
            self::Mobilizer => 'Mobilizer',
            self::FoodHostelSupervisor => 'Food & Hostel Supervisor',
            self::Housekeeper => 'Housekeeper',
            self::QTeam => 'Q Team',
            self::Counsellor => 'Counsellor',
            self::Receptionist => 'Receptionist',
            self::Mis => 'MIS',
            self::PlacementOfficer => 'Placement Officer',
            self::Warden => 'Warden',
            self::Watchman => 'Watchman',
        };
    }

    public function canSubmitAdmissions(): bool
    {
        return match ($this) {
            self::Trainer, self::Mobilizer, self::Housekeeper, self::Mis => true,
            default => false,
        };
    }

    /**
     * Reserved for later modules. No Food or Hostel screens are registered from these keys.
     *
     * @return list<string>
     */
    public function reservedPermissions(): array
    {
        if ($this !== self::FoodHostelSupervisor) {
            return [];
        }

        return [
            'food_expenses',
            'hostel_expenses',
            'daily_food_consumption',
            'hostel_occupancy',
        ];
    }

    /**
     * Login roles a coordinator or center manager can assign. Center Manager is added by the create form.
     *
     * @return array<string, string>
     */
    public static function assignableOptions(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::assignableOptions();
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    public static function tryFromMixed(?string $value): self
    {
        if ($value === null || $value === '') {
            return self::Mobilizer;
        }

        return self::tryFrom($value) ?? self::Mobilizer;
    }
}
