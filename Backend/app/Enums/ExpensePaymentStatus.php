<?php

namespace App\Enums;

enum ExpensePaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case SettledViaWallet = 'settled_via_wallet';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Pending Payment',
            self::Paid => 'Paid',
            self::SettledViaWallet => 'Settled via Wallet',
        };
    }
}
