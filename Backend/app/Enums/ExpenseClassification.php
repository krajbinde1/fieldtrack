<?php

namespace App\Enums;

enum ExpenseClassification: string
{
    case Asset = 'asset';
    case Operating = 'operating';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Asset / Capital Expense',
            self::Operating => 'Revenue / Operating Expense',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}