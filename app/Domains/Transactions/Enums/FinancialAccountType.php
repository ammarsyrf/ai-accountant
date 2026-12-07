<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Enums;

enum FinancialAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case EWallet = 'ewallet';
    case Card = 'card';
    case Savings = 'savings';
    case Investment = 'investment';

    public function defaultCoaCode(): string
    {
        return match ($this) {
            self::Cash => '1110',
            self::Bank => '1120',
            self::EWallet => '1130',
            self::Card => '2110',
            self::Savings => '1200',
            self::Investment => '1300',
        };
    }
}
