<?php

declare(strict_types=1);

namespace App\Domains\Wealth\Enums;

enum LiabilityStatus: string
{
    case Active = 'active';
    case PaidOff = 'paid_off';
    case Closed = 'closed';
}
