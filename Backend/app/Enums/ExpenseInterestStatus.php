<?php

namespace App\Enums;

enum ExpenseInterestStatus: string
{
    case VerificationPending = 'paid_date_verification_pending';
    case Active = 'interest_active';
    case PartiallyClosed = 'partially_closed';
    case Closed = 'interest_closed';
    case NotApplicable = 'not_applicable';

    public function label(): string
    {
        return match ($this) {
            self::VerificationPending => 'Paid Date Verification Pending',
            self::Active => 'Interest Active',
            self::PartiallyClosed => 'Partially Closed',
            self::Closed => 'Interest Closed',
            self::NotApplicable => 'Not Applicable',
        };
    }
}
