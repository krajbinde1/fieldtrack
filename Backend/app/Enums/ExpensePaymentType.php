<?php

namespace App\Enums;

enum ExpensePaymentType: string
{
    case Wallet = 'wallet';
    case Reimbursement = 'reimbursement';
    case VendorPayment = 'vendor_payment';

    public function label(): string
    {
        return match ($this) {
            self::Wallet => 'Center Wallet / Petty Cash',
            self::Reimbursement => 'Reimbursement',
            self::VendorPayment => 'Vendor Payment',
        };
    }

    public function completedLabel(): string
    {
        return match ($this) {
            self::Wallet => 'Wallet Payment',
            self::Reimbursement => 'Reimbursement',
            self::VendorPayment => 'Vendor Payment',
        };
    }

    public function usesCenterWallet(): bool
    {
        return $this === self::Wallet;
    }
}
