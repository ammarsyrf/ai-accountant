<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Enums;

enum AssetType: string
{
    case Property = 'property';
    case Vehicle = 'vehicle';
    case Electronics = 'electronics';
    case Investment = 'investment';
    case Receivable = 'receivable';
    case Other = 'other';

    public function defaultCoaCode(): string
    {
        return match ($this) {
            self::Investment => '1300',
            self::Receivable => '1400',
            self::Property, self::Vehicle, self::Electronics, self::Other => '1500',
        };
    }
}
