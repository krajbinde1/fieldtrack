<?php

namespace App\Enums;

enum WalletTransactionType: string
{
    case OpeningBalance = 'opening_balance';
    case FundTransfer = 'petty_cash_fund_transfer';
    case ApprovedExpense = 'approved_wallet_expense';
    case FundReturn = 'fund_return';
    case CreditReversal = 'credit_reversal';
    case DebitReversal = 'debit_reversal';
    case Adjustment = 'authorized_adjustment';

    public function label(): string
    {
        return match ($this) {
            self::OpeningBalance => 'Opening Balance',
            self::FundTransfer => 'Petty Cash Fund Transfer',
            self::ApprovedExpense => 'Approved Wallet Expense',
            self::FundReturn => 'Fund Return',
            self::CreditReversal => 'Credit Reversal',
            self::DebitReversal => 'Debit Reversal',
            self::Adjustment => 'Authorized Adjustment',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            if ($case === self::OpeningBalance) {
                continue;
            }
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
