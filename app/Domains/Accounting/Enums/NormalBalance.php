<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Enums;

enum NormalBalance: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
