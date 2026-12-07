<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Enums;

enum LiabilityType: string
{
    case Loan = 'loan';
    case Mortgage = 'mortgage';
    case CreditCard = 'credit_card';
    case Payable = 'payable';
    case Other = 'other';

    public function defaultCoaCode(): string
    {
        return match ($this) {
            self::CreditCard => '2110',
            self::Payable => '2120',
            self::Loan, self::Mortgage, self::Other => '2200',
        };
    }
}
