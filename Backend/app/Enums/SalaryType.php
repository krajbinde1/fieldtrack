<?php

namespace App\Enums;

enum SalaryType: string
{
    case Salaried = 'salaried';
    case NonSalaried = 'non_salaried';

    public function label(): string
    {
        return match ($this) {
            self::Salaried => 'Salaried',
            self::NonSalaried => 'Non-Salaried',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Salaried->value => self::Salaried->label(),
            self::NonSalaried->value => self::NonSalaried->label(),
        ];
    }
}
