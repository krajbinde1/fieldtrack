<?php

namespace App\Enums;

enum ExpensePaymentType: string
{
    case Wallet = 'wallet';
    case Reimbursement = 'reimbursement';

    public function label(): string
    {
        return match ($this) {
            self::Wallet => 'Center Wallet / Petty Cash',
            self::Reimbursement => 'Reimbursement',
        };
    }
}
