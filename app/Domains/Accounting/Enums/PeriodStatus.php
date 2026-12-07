<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Enums;

enum PeriodStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
